<?php

namespace Hata\Livewire\Admin\Settings\Concerns;

use Closure;
use Hata\Actions\Media\CreateStorageLink;
use Hata\Actions\Media\MoveMediaToDisk;
use Hata\Actions\Media\OptimizeImage;
use Hata\Actions\Settings\TestStorageConnection;
use Hata\Exceptions\StorageLinkException;
use Hata\Models\Media;
use Hata\Notifications\Notification;
use Hata\Support\Media\DirectServing;
use Hata\Support\Media\MediaDisks;
use Hata\Support\Media\OptimizationRun;
use Hata\Support\Media\OptimizationRunStore;
use Hata\Support\Media\ServerCapabilities;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * What the media settings show and do beside their form: the connection test, the direct-serving status and its
 * storage link, the "optimize existing" card, the "files on the other disk" count, the server's upload cap and the
 * confirmation before a save that moves where existing s3 files are looked up. Used by `MediaSettingsPage`, whose
 * guard authorizes every request, so the actions here check nothing themselves.
 *
 * @property-read bool $hasS3Files
 * @property-read int $filesOnOtherDisk
 * @property-read string $directState
 * @property-read bool $avifSupported
 * @property-read string|null $serverCap
 * @property-read array{enabled: bool, run: OptimizationRun|null, count: int, saving: string} $optimizationCard
 * @property-read bool $hasStoredS3Secret
 * @property-read bool $hasEnvS3Secret
 */
trait InteractsWithMediaSettings
{
    /**
     * The maximum side of an optimized image, in pixels, or "none".
     */
    public const array MEDIA_MAX_SIDES = ['1920', '2560', '3840', 'none'];

    /**
     * The connection fields a change of which moves where existing s3 files are looked up.
     */
    public const array S3_LOCATION_FIELDS = ['media_s3_bucket', 'media_s3_endpoint', 'media_s3_prefix', 'media_s3_public_url'];

    /**
     * Asks for confirmation when the bucket, endpoint, prefix or public URL change while files are on s3.
     */
    public bool $showS3ChangeModal = false;

    /**
     * The "optimize existing" card's count and estimated saving, read once per page load (the card's two sums), so a
     * re-render of the page (a connection test, the direct-serving refresh) never repeats them.
     *
     * @var array{count: int, saving: string}|null
     */
    #[Locked]
    public ?array $optimizationTotals = null;

    /**
     * The last "Test connection" result, null until one runs or after a connection field changes.
     *
     * @var array{ok: bool, message: string}|null
     */
    public ?array $storageTest = null;

    /**
     * The count behind filesOnOtherDisk(), kept in the component's state: no update of the form can change it (the
     * saved storage changes only on save, which reloads the page, and moves run on another page).
     */
    #[Locked]
    public ?int $filesOnOtherDiskCount = null;

    private bool $s3ChangeConfirmed = false;

    /**
     * A value of the form as it stands (saved or not), by setting key.
     */
    abstract protected function mediaFormValue(string $key): mixed;

    /**
     * A test result describes the values it ran with, so it goes away when they change (`data.…`).
     */
    public function updated(string $name): void
    {
        $key = Str::after($name, '.');

        if (str_starts_with($key, 'media_s3_') || $key === 'media_storage') {
            $this->storageTest = null;
        }
    }

    /**
     * False, with the confirmation dialog open, when the save would move where existing s3 files are looked up and
     * the admin has not confirmed it yet.
     *
     * @param  bool  $locationChanged  whether the bucket, endpoint, prefix or public URL change
     */
    protected function confirmsS3Location(bool $locationChanged): bool
    {
        if ($this->s3ChangeConfirmed || ! $this->movesS3Files($locationChanged)) {
            return true;
        }

        $this->showS3ChangeModal = true;

        return false;
    }

    /**
     * Save after the admin confirmed that the existing s3 files are already at the new location.
     */
    public function confirmS3Change(): void
    {
        $this->showS3ChangeModal = false;
        $this->s3ChangeConfirmed = true;

        $this->save();
    }

    /**
     * Whether any media row is on the `s3` disk, the one the connection settings configure.
     */
    #[Computed]
    public function hasS3Files(): bool
    {
        return Media::query()->where('disk', 's3')->exists();
    }

    /**
     * Number of media files the move page would offer for the saved storage: files not where an upload would put them.
     * Counted once per page load, when the page first renders. None while the storage is not one the move page can
     * move to (the private `local` mode set in `.env`).
     */
    #[Computed]
    public function filesOnOtherDisk(): int
    {
        $disk = (string) config('hata.media.disk');

        if (! in_array($disk, MoveMediaToDisk::TARGETS, true)) {
            return 0;
        }

        return $this->filesOnOtherDiskCount ??= MoveMediaToDisk::candidates($disk)->count();
    }

    /**
     * Whether the saved local storage is served as static files, one of the DirectServing states.
     */
    #[Computed]
    public function directState(): string
    {
        return app(DirectServing::class)->state();
    }

    #[Computed]
    public function avifSupported(): bool
    {
        return app(ServerCapabilities::class)->supportsAvif();
    }

    /**
     * The server upload cap as text, null when PHP sets none.
     */
    #[Computed]
    public function serverCap(): ?string
    {
        $bytes = app(ServerCapabilities::class)->uploadCapBytes();

        return $bytes === null ? null : Number::fileSize($bytes);
    }

    /**
     * The "optimize existing files" card: the run in progress, or how many stored images don't match the saved settings
     * and a rough saving (85% of the size of never-optimized files, 20% of the rest). Two SQL sums, no rows loaded.
     *
     * @return array{enabled: bool, run: OptimizationRun|null, count: int, saving: string}
     */
    #[Computed]
    public function optimizationCard(): array
    {
        if (! config('hata.media.optimize.enabled')) {
            return ['enabled' => false, 'run' => null, 'count' => 0, 'saving' => ''];
        }

        $fingerprint = app(OptimizeImage::class)->fingerprint();
        $run = app(OptimizationRunStore::class)->get();

        if ($run !== null && in_array($run->status, ['running', 'paused'], true) && ! $run->isStale($fingerprint)) {
            return ['enabled' => true, 'run' => $run, 'count' => 0, 'saving' => ''];
        }

        if ($this->optimizationTotals !== null) {
            return ['enabled' => true, 'run' => null, ...$this->optimizationTotals];
        }

        $totals = Media::query()
            ->optimizationCandidates($fingerprint)
            ->reorder()
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('coalesce(sum(case when optimized_with is null then size else 0 end), 0) as fresh_size')
            ->selectRaw('coalesce(sum(case when optimized_with is null then 0 else size end), 0) as old_size')
            ->first();

        $saving = (int) round((float) $totals->fresh_size * 0.85 + (float) $totals->old_size * 0.20);

        $this->optimizationTotals = ['count' => (int) $totals->total, 'saving' => Media::formatBytes($saving)];

        return ['enabled' => true, 'run' => null, ...$this->optimizationTotals];
    }

    #[Computed]
    public function hasStoredS3Secret(): bool
    {
        return app(SiteSettings::class)->has('media_s3_secret');
    }

    /**
     * A secret key that comes from the server configuration (.env) rather than from a saved setting.
     */
    #[Computed]
    public function hasEnvS3Secret(): bool
    {
        return ! $this->hasStoredS3Secret() && filled(config('filesystems.disks.s3.secret'));
    }

    /**
     * Create the `public/storage` link, then probe it in the browser so the status line settles right away.
     */
    public function createStorageLink(CreateStorageLink $createStorageLink): void
    {
        try {
            $createStorageLink->handle(Auth::user());
        } catch (StorageLinkException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        unset($this->directState);
        Notification::make()->title(__('hata::site_settings.media.storage.direct.link_created'))->success()->send();
        // The status line refreshes itself on the `media-direct-checked` event once the result is recorded.
        $this->js('window.checkMediaDirect?.(true)');
    }

    /**
     * Try the storage with the values in the form (saved or not), at most 10 times a minute per user.
     */
    public function testStorageConnection(TestStorageConnection $connectionTest): void
    {
        $limiterKey = 'storage-test:'.Auth::id();

        if (RateLimiter::tooManyAttempts($limiterKey, 10)) {
            $this->storageTest = [
                'ok' => false,
                'message' => __('hata::site_settings.media.storage.errors.rate_limited', ['seconds' => RateLimiter::availableIn($limiterKey)]),
            ];

            return;
        }

        RateLimiter::hit($limiterKey, 60);

        $values = [];

        foreach (['media_s3_endpoint', 'media_s3_region', 'media_s3_bucket', 'media_s3_key', 'media_s3_secret', 'media_s3_path_style', 'media_s3_prefix'] as $key) {
            $values[$key] = $this->mediaFormValue($key);
        }

        $result = $connectionTest->handle(MediaDisks::connectionConfig($values));

        $this->storageTest = [
            'ok' => $result['ok'],
            'message' => $result['ok'] ? __('hata::site_settings.media.storage.test_ok') : ($result['message'] ?? ''),
        ];
    }

    /**
     * Refuses a limit above what PHP accepts (upload_max_filesize, post_max_size), but only when the value differs
     * from the one in effect, so untouched defaults never block a save.
     */
    protected function withinServerCap(string $configPath): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($configPath): void {
            if ((int) $value === (int) config($configPath)) {
                return;
            }

            $cap = app(ServerCapabilities::class)->uploadCapBytes();

            if ($cap !== null && (int) $value * 1024 * 1024 > $cap) {
                $fail(__('hata::media.errors.limit_above_server', ['size' => Number::fileSize($cap)]));
            }
        };
    }

    /**
     * Whether the save changes where existing s3 files are looked up while some media rows are on s3. A cleared
     * bucket or key is refused by the action, so there is no point asking first.
     */
    private function movesS3Files(bool $locationChanged): bool
    {
        if (! $locationChanged || blank($this->mediaFormValue('media_s3_bucket')) || blank($this->mediaFormValue('media_s3_key'))) {
            return false;
        }

        // The connection settings belong to the `s3` disk.
        return $this->hasS3Files;
    }
}
