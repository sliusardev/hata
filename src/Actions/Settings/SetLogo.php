<?php

namespace Hata\Actions\Settings;

use Hata\Contracts\HataUser;
use Hata\Support\Settings\SiteLogo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class SetLogo
{
    public function __construct(private SettingImage $image) {}

    /**
     * Use a library image as the light or dark logo and record where it is used.
     *
     * @throws ValidationException when the file is missing, not an image or not a logo format (error key `media`)
     */
    public function handle(HataUser $actor, string $variant, int $mediaId): void
    {
        Gate::forUser($actor)->authorize('settings.edit');

        if (! in_array($variant, SiteLogo::VARIANTS, true)) {
            throw new InvalidArgumentException("Unknown logo variant [{$variant}].");
        }

        $this->image->set($actor, "logo_{$variant}", $mediaId, SiteLogo::EXTENSIONS, (string) __("hata::site_settings.logo.{$variant}"));
    }

    /**
     * Store the media id as the logo and record the usage, without any checks.
     * Callers must have validated the id (`handle()`).
     */
    public function assign(string $variant, int $mediaId): void
    {
        $this->image->assign("logo_{$variant}", $mediaId);
    }
}
