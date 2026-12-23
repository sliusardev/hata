<?php

namespace Hata\Actions\Settings;

use Hata\Contracts\HataUser;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Models\Setting;
use Hata\Rules\MediaSelection;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A setting that holds a library image (a logo, the image for sharing, the picture of the sign-in pages): the
 * permissions, the file's checks and the row that says where it is used.
 */
class SettingImage
{
    public function __construct(private SiteSettings $settings) {}

    /**
     * @param  list<string>  $extensions
     *
     * @throws ValidationException when the file is missing, not an image or not one of the formats (error key `media`)
     */
    public function set(HataUser $actor, string $key, int $mediaId, array $extensions, string $label): void
    {
        Gate::forUser($actor)->authorize('settings.edit');

        // Without media.view a file can't be browsed, so only the image already in place may be kept.
        if (config((string) $this->settings->definition($key)?->config) !== $mediaId) {
            Gate::forUser($actor)->authorize('viewAny', Media::class);
        }

        Validator::make(
            ['media' => $mediaId],
            ['media' => [new MediaSelection(accept: 'image', multiple: false, extensions: $extensions)]],
            attributes: ['media' => $label],
        )->validate();

        $this->assign($key, $mediaId);
    }

    /**
     * Store the media id and record the usage, without any checks: callers must have validated the id (`set()`).
     */
    public function assign(string $key, int $mediaId): void
    {
        DB::transaction(function () use ($key, $mediaId): void {
            $this->settings->put([$key => $mediaId]);

            MediaUsage::sync(Setting::query()->where('key', $key)->firstOrFail(), $key, [$mediaId]);
        });
    }

    /**
     * Stop using the image. The file stays in the library.
     */
    public function remove(HataUser $actor, string $key): void
    {
        Gate::forUser($actor)->authorize('settings.edit');

        DB::transaction(function () use ($key): void {
            $setting = Setting::query()->where('key', $key)->first();

            if ($setting !== null) {
                MediaUsage::sync($setting, $key, []);
            }

            $this->settings->put([$key => null]);
        });
    }
}
