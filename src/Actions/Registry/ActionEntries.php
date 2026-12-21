<?php

namespace Hata\Actions\Registry;

use Hata\Actions\Action;
use Hata\Actions\ActionPlace;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;

/**
 * What one placement of one target reads from its `ActionRegistry`: the actions resolved for that target, after the
 * owner's own (`TargetedRegistry::resolve()`'s `$own`).
 *
 * @internal
 *
 * @extends Registry<ActionEntry>
 */
final class ActionEntries extends Registry
{
    public function __construct(private readonly ActionPlace $place) {}

    public function name(): string
    {
        return $this->place->value.' action';
    }

    public function describe(Entry $entry): string
    {
        $action = $entry->action;
        $what = match (true) {
            $action->hasUrl() => 'link',
            $action->hasForm() => 'form',
            $action->hasModal() => 'confirmed',
            default => 'action',
        };

        return $what.' ['.$action::class.']'.($entry->page !== null ? " on the {$entry->page} page" : '');
    }

    /**
     * Action names are camelCase: they travel in `wire:click`.
     */
    protected function keyPattern(): string
    {
        return Action::NAME_PATTERN;
    }

    protected function keyProblem(): string
    {
        return 'its name is not camelCase letters and digits (forceDelete)';
    }

    protected function validate(Entry $entry): ?string
    {
        $problem = $entry->action->problemIn($this->place);

        return $problem === null ? null : 'it '.$problem;
    }
}
