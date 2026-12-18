<?php

namespace Hata\Actions\Registry;

use Hata\Actions\ActionPlace;

/**
 * The action registries of the placements a module extends (`Hata::recordActions()`, `bulkActions()`,
 * `toolbarActions()`, `headerActions()`, `formActions()`), one per placement, made on first use. Bound as a
 * singleton.
 */
final class ActionRegistries
{
    /**
     * The placements a module's registry serves.
     */
    public const array PLACES = [ActionPlace::Record, ActionPlace::Bulk, ActionPlace::Toolbar, ActionPlace::Header, ActionPlace::Form];

    /**
     * @var array<string, ActionRegistry>
     */
    private array $registries = [];

    public function for(ActionPlace $place): ActionRegistry
    {
        return $this->registries[$place->value] ??= new ActionRegistry($place);
    }

    /**
     * Every registry made so far (for `hata:admin`), by placement.
     *
     * @return array<string, ActionRegistry>
     */
    public function all(): array
    {
        $all = [];

        foreach (self::PLACES as $place) {
            $all[$place->value] = $this->for($place);
        }

        return $all;
    }
}
