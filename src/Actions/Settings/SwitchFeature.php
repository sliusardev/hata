<?php

namespace Hata\Actions\Settings;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Features\Features;
use Illuminate\Support\Facades\Gate;

class SwitchFeature
{
    public function __construct(private readonly Features $features) {}

    /**
     * Switches a feature on or off for the whole site, at once. Needs `features.edit`.
     *
     * @throws ProtectedActionException for a feature that has no switch
     */
    public function handle(HataUser $actor, string $key, bool $on): void
    {
        Gate::forUser($actor)->authorize('features.edit');

        if (! $this->features->has($key)) {
            throw ProtectedActionException::because('hata::features.messages.unknown');
        }

        $this->features->switch([$key => $on]);
    }
}
