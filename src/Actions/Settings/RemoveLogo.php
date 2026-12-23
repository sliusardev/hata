<?php

namespace Hata\Actions\Settings;

use Hata\Contracts\HataUser;
use Hata\Support\Settings\SiteLogo;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class RemoveLogo
{
    public function __construct(private SettingImage $image) {}

    /**
     * Stop using the light or dark logo. The file stays in the library; the other logo (or the default mark) takes its place.
     */
    public function handle(HataUser $actor, string $variant): void
    {
        Gate::forUser($actor)->authorize('settings.edit');

        if (! in_array($variant, SiteLogo::VARIANTS, true)) {
            throw new InvalidArgumentException("Unknown logo variant [{$variant}].");
        }

        $this->image->remove($actor, "logo_{$variant}");
    }
}
