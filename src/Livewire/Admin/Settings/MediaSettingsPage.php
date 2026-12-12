<?php

namespace Hata\Livewire\Admin\Settings;

use Hata\Actions\Settings\UpdateSiteSettings;
use Hata\Contracts\HataUser;
use Hata\Exceptions\StorageSettingsException;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Radio;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Slider;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Livewire\Admin\Settings\Concerns\InteractsWithMediaSettings;
use Hata\Pages\SettingsPage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * The Media tab of Site settings (`/admin/settings/media`, `admin.pages.media-settings`): optimization on upload (its
 * options shown while it is on, without a request), upload limits (a changed one checked against the server's cap)
 * and where new files are stored (this server or an S3-compatible service, whose connection card shows for s3 or while
 * files are on s3). What the page shows beside its fields and its actions (the connection test, the direct-serving
 * status, the "optimize existing" card, the "other disk" count, the confirmation dialog) are
 * `InteractsWithMediaSettings`.
 *
 * Storage fields are stored only when changed, so an untouched one keeps following `.env`; saving ends the private
 * `local` mode of `.env` (decision 52). A changed connection is tested by `UpdateSiteSettings` before it is stored (its
 * refusal is a field error), and a change of where existing s3 files are looked up asks for confirmation first.
 *
 * Cost on the page's own requests: whether files are on s3 and the "other disk" count once per page load (kept in the
 * locked state), the same `exists` query again on a save that changes where s3 files are looked up, the optimization card's two sums when optimization is
 * saved as on and the user has `media.edit`, the direct-serving state from the stored settings.
 */
final class MediaSettingsPage extends SettingsPage
{
    use InteractsWithMediaSettings;

    /**
     * Whether files were on s3 when the page was opened: the connection card then stays in view whatever the choice.
     * Read once per page load, so the form's later requests do not ask again.
     */
    #[Locked]
    public ?bool $s3FilesOnLoad = null;

    public function title(): string
    {
        return (string) __('hata::site_settings.media.heading');
    }

    public function navigationIcon(): string
    {
        return 'adjustments-horizontal';
    }

    public function navigationSort(): int
    {
        return 70;
    }

    public function form(): array
    {
        $optimizing = "\$get('media_optimize')";
        $requiredWithS3 = 'required_if:data.media_storage,s3';
        $s3 = Section::make('hata::site_settings.media.storage.s3')->columns(['sm' => 2])->schema([
            TextInput::make('media_s3_endpoint')->label('hata::site_settings.media.storage.endpoint')->helperText('hata::site_settings.media.storage.endpoint_description')->placeholder('https://s3.example.com')->rules(['url:http,https']),
            TextInput::make('media_s3_region')->label('hata::site_settings.media.storage.region')->placeholder('us-east-1')->rules([$requiredWithS3, 'max:64']),
            TextInput::make('media_s3_bucket')->label('hata::site_settings.media.storage.bucket')->rules([$requiredWithS3]),
            TextInput::make('media_s3_prefix')->label('hata::site_settings.media.storage.prefix')->helperText('hata::site_settings.media.storage.prefix_description')->placeholder('prod'),
            TextInput::make('media_s3_key')->label('hata::site_settings.media.storage.key')->rules([$requiredWithS3]),
            $this->secretField(),
            Toggle::make('media_s3_path_style')->label('hata::site_settings.media.storage.path_style')->helperText('hata::site_settings.media.storage.path_style_description')->columnSpan('full'),
            TextInput::make('media_s3_public_url')->label('hata::site_settings.media.storage.public_url')->helperText('hata::site_settings.media.storage.public_url_description')->placeholder('https://cdn.example.com')->rules(['url:http,https'])->columnSpan('full'),
            Placeholder::make('media_storage_test')->blade('hata::partials.admin.settings.media.storage-test')->columnSpan('full'),
        ]);

        return [
            Section::make('hata::site_settings.media.optimize_section')->schema([
                Toggle::make('media_optimize')->label('hata::site_settings.media.optimize')->helperText('hata::site_settings.media.optimize_description'),
                Select::make('media_max_side')
                    ->label('hata::site_settings.media.max_side')
                    ->helperText('hata::site_settings.media.max_side_description')
                    ->options(array_combine(self::MEDIA_MAX_SIDES, array_map(fn (string $side): string => "hata::site_settings.media.max_side_{$side}", self::MEDIA_MAX_SIDES)))
                    ->required()
                    ->visibleJs($optimizing),
                Slider::make('media_quality')
                    ->label('hata::site_settings.media.quality')
                    ->range(50, 100)
                    ->rangeLabels('hata::site_settings.media.quality_smaller', 'hata::site_settings.media.quality_better')
                    ->required()
                    ->visibleJs($optimizing),
                Radio::make('media_format')
                    ->label('hata::site_settings.media.format')
                    ->options(['webp' => 'hata::site_settings.media.format_webp', 'original' => 'hata::site_settings.media.format_original', 'avif' => 'hata::site_settings.media.format_avif'])
                    ->descriptions([
                        'webp' => 'hata::site_settings.media.format_webp_description',
                        'avif' => $this->avifSupported ? 'hata::site_settings.media.format_avif_later' : 'hata::site_settings.media.format_avif_unsupported',
                    ])
                    // AVIF is listed for what is coming: OptimizeImage takes webp and original only.
                    ->disableOptionWhen(fn (string $value): bool => $value === 'avif')
                    ->required()
                    ->visibleJs($optimizing),
                Toggle::make('media_strip_exif')->label('hata::site_settings.media.strip_exif')->helperText('hata::site_settings.media.strip_exif_description')->visibleJs($optimizing),
                Toggle::make('media_client_resize')->label('hata::site_settings.media.client_resize')->helperText('hata::site_settings.media.client_resize_description')->visibleJs($optimizing),
                Toggle::make('media_keep_originals')->label('hata::site_settings.media.keep_originals')->helperText('hata::site_settings.media.keep_originals_description')->visibleJs($optimizing),
                Placeholder::make('media_optimize_existing')
                    ->blade('hata::partials.admin.settings.media.optimize-existing')
                    ->visible(fn (): bool => Gate::allows('media.edit'))
                    ->visibleJs($optimizing),
            ]),
            Section::make('hata::site_settings.media.limits_section')->columns(['sm' => 2])->schema([
                TextInput::make('media_max_image_mb')->label('hata::site_settings.media.max_image_mb')->integer()->required()->rules(['between:1,512', $this->withinServerCap('hata.media.limits.image_mb')]),
                TextInput::make('media_max_document_mb')->label('hata::site_settings.media.max_document_mb')->integer()->required()->rules(['between:1,512', $this->withinServerCap('hata.media.limits.document_mb')]),
                Placeholder::make('media_server_cap')
                    ->blade('hata::partials.admin.settings.media.server-cap')
                    ->visible(fn (): bool => $this->serverCap !== null)
                    ->columnSpan('full'),
            ]),
            Section::make('hata::site_settings.media.storage.section')->schema([
                Radio::make('media_storage')
                    ->label('hata::site_settings.media.storage.where')
                    ->helperText('hata::site_settings.media.storage.where_description')
                    ->options(['public' => 'hata::site_settings.media.storage.public', 's3' => 'hata::site_settings.media.storage.s3'])
                    ->descriptions(['public' => 'hata::site_settings.media.storage.public_description', 's3' => 'hata::site_settings.media.storage.s3_description'])
                    ->required(),
                Placeholder::make('media_storage_status')->blade('hata::partials.admin.settings.media.storage-status'),
            ]),
            // While files are on s3 its connection stays in view whatever the choice, as it still serves them.
            ($this->s3FilesOnLoad ??= $this->hasS3Files) ? $s3 : $s3->visibleJs("\$get('media_storage') === 's3'"),
        ];
    }

    /**
     * The page with its confirmation dialog, which sits outside the form.
     */
    public function render(): View
    {
        return view('hata::admin.settings.media');
    }

    protected function mediaFormValue(string $key): mixed
    {
        return $this->data[$key] ?? null;
    }

    /**
     * The longest side as its option (`none` for no scaling), the storage as "This server" unless the disk is s3
     * (the private `local` mode of `.env` included), the public URL and the prefix without slashes at their ends.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $maxSide = $data['media_max_side'] ?? null;

        $data['media_max_side'] = is_int($maxSide) && $maxSide > 0 ? (string) $maxSide : 'none';
        $data['media_storage'] = ($data['media_storage'] ?? null) === 's3' ? 's3' : 'public';

        // as Save trims them, so an untouched `AWS_URL=https://cdn.example.com/` never looks changed
        foreach (['media_s3_public_url', 'media_s3_prefix'] as $key) {
            if (is_string($data[$key] ?? null)) {
                $data[$key] = trim($data[$key], '/');
            }
        }

        return $data;
    }

    /**
     * The public URL and the prefix without slashes at their ends, so `/prod/` is the `prod` already stored.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach (['media_s3_public_url', 'media_s3_prefix'] as $key) {
            if (is_string($data[$key] ?? null)) {
                $data[$key] = trim($data[$key], '/');
            }
        }

        return $data;
    }

    /**
     * Saving ends the private `HATA_MEDIA_DISK=local` mode (decision 52): the form opens it as "This server", so that
     * choice would look untouched; it is stored as `public` instead, which never runs the connection test.
     */
    protected function changedData(array $data): array
    {
        $changed = parent::changedData($data);

        if (config('hata.media.disk') === 'local' && ! array_key_exists('media_storage', $changed)) {
            $changed['media_storage'] = $data['media_storage'] ?? 'public';
        }

        return $changed;
    }

    /**
     * Asks for confirmation before a save that moves where existing s3 files are looked up.
     */
    protected function beforeSave(array $changed): bool
    {
        return $this->confirmsS3Location(array_intersect_key($changed, array_flip(self::S3_LOCATION_FIELDS)) !== []);
    }

    /**
     * `UpdateSiteSettings` stores the values (`none` as no longest side) and tests a changed connection first; its
     * refusal goes on the field it names.
     */
    protected function persist(array $changed): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        if (array_key_exists('media_max_side', $changed)) {
            $changed['media_max_side'] = is_numeric($changed['media_max_side']) ? (int) $changed['media_max_side'] : 0;
        }

        try {
            app(UpdateSiteSettings::class)->handle($actor, $changed);
        } catch (StorageSettingsException $exception) {
            throw ValidationException::withMessages(["data.{$exception->field}" => $exception->getMessage()]);
        }
    }

    /**
     * The secret key: never sent to the browser, stored encrypted when typed, kept when left empty. Required for s3
     * while no key is saved nor set in `.env`.
     */
    private function secretField(): TextInput
    {
        $field = TextInput::make('media_s3_secret')
            ->label('hata::site_settings.media.storage.secret')
            ->password()
            ->revealable()
            ->rules([Rule::requiredIf(fn (): bool => ($this->data['media_storage'] ?? null) === 's3' && blank(config('filesystems.disks.s3.secret'))), 'max:1000']);

        return match (true) {
            $this->hasStoredS3Secret => $field->helperText('hata::site_settings.media.storage.secret_keep'),
            $this->hasEnvS3Secret => $field->helperText('hata::site_settings.media.storage.secret_env'),
            default => $field,
        };
    }
}
