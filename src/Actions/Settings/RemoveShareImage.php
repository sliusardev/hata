<?php

namespace Hata\Actions\Settings;

use Hata\Contracts\HataUser;

class RemoveShareImage
{
    public function __construct(private SettingImage $image) {}

    /**
     * Stop using the image for sharing. The file stays in the library.
     */
    public function handle(HataUser $actor): void
    {
        $this->image->remove($actor, 'og_image');
    }
}
