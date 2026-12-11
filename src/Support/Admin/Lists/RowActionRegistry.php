<?php

namespace Hata\Support\Admin\Lists;

use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;

/**
 * What one list reads from `RowActions`: the row actions resolved for its target.
 *
 * @extends Registry<RowAction>
 */
final class RowActionRegistry extends Registry
{
    public function name(): string
    {
        return 'row action';
    }

    public function describe(Entry $entry): string
    {
        $kind = match (true) {
            $entry->isLink() => 'link',
            $entry->action !== null => 'action'.($entry->ownerClass !== null ? " of [{$entry->ownerClass}]" : ''),
            default => "handler [{$entry->handler}]",
        };

        return $kind.($entry->isInline() ? ", {$entry->display}" : '').($entry->isConfirmationRequired() ? ', confirmed' : '');
    }

    /**
     * An action's permission needs the record, so the registry lets every action through and the list asks
     * `RowAction::allows()` per record.
     */
    public function allows(HataUser $user, Entry $entry, ?object $context = null): bool
    {
        return true;
    }

    /**
     * Action keys travel in `wire:click` calls, so they hold no dots.
     */
    protected function keyPattern(): string
    {
        return '/^[a-z0-9]+([_-][a-z0-9]+)*\z/';
    }

    protected function keyProblem(): string
    {
        return 'its key is not lowercase letters and digits joined by hyphens or underscores';
    }

    protected function validate(Entry $entry): ?string
    {
        if (count(array_filter([$entry->isLink(), $entry->handler !== null, $entry->action !== null])) !== 1) {
            return 'it needs one of a url, a handler or an action closure, not several or none';
        }

        if (! in_array($entry->display, ['menu', 'button', 'link', 'icon'], true)) {
            return "its display [{$entry->display}] is not menu, button, link or icon";
        }

        if (! in_array($entry->color, [null, 'primary', 'danger'], true)) {
            return "its color [{$entry->color}] is not primary or danger";
        }

        if ($entry->handler !== null && ! class_exists($entry->handler)) {
            return "its handler [{$entry->handler}] is not a class";
        }

        if ($entry->handler !== null && ! method_exists($entry->handler, '__invoke')) {
            return "its handler [{$entry->handler}] has no __invoke method";
        }

        if ($entry->view !== null && ! view()->exists($entry->view)) {
            return "its view [{$entry->view}] does not exist";
        }

        return null;
    }
}
