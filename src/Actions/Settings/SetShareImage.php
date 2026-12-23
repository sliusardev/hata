<?php

namespace Hata\Actions\Settings;

use Hata\Contracts\HataUser;
use Hata\Support\Seo\PageMeta;
use Illuminate\Validation\ValidationException;

class SetShareImage
{
    public function __construct(private SettingImage $image) {}

    /**
     * Use a library image as the site's image for sharing and record where it is used.
     *
     * @throws ValidationException when the file is missing, not an image or not a shareable format (error key `media`)
     */
    public function handle(HataUser $actor, int $mediaId): void
    {
        $this->image->set($actor, 'og_image', $mediaId, PageMeta::IMAGE_EXTENSIONS, (string) __('hata::site_settings.seo.image'));
    }
}
