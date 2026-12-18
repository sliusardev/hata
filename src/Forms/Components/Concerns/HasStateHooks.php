<?php

namespace Hata\Forms\Components\Concerns;

use Closure;
use Hata\Forms\Get;
use Hata\Forms\Set;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Evaluator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Js;
use InvalidArgumentException;

/**
 * A field's server-side state hooks, with Filament 5's names and semantics: `afterStateHydrated()` (after the form is
 * filled), `beforeStateDehydrated()` (before its stored values are taken, after validation), `live()` and
 * `afterStateUpdated()` (each time Livewire updates the field's state). Each closure is called by the names of its
 * parameters (`Evaluator::evaluate()`), `Get $get` and `Set $set` also by their type, and works on the whole form state
 * through them (a dotted path from the form's root). Nothing runs for a field that declares none: the form checks one
 * property per field. A resource's and a page's field only (`problemIn()`, `problemInRow()`).
 */
trait HasStateHooks
{
    /**
     * Called once the form's state is filled (`afterStateHydrated()`), or null.
     */
    public ?Closure $afterStateHydratedCallback = null;

    /**
     * Called before the field's value is dehydrated into its stored value (`beforeStateDehydrated()`), or null.
     */
    public ?Closure $beforeStateDehydratedCallback = null;

    /**
     * Called after Livewire updates the field's state (`afterStateUpdated()`), or null.
     */
    public ?Closure $afterStateUpdatedCallback = null;

    /**
     * Whether the browser sends a change of the field's value at once (`live()`), instead of with the next request.
     */
    public bool $isLive = false;

    /**
     * With `live(onBlur: true)`: sent when the focus leaves the field, not while typing.
     */
    public bool $isLiveOnBlur = false;

    /**
     * The pause in milliseconds after the last change before a live field's value is sent.
     */
    public int $liveDebounce = 150;

    /**
     * Runs when the form is filled (Filament's name): on the first fill, on the refill after a save and on a page
     * form's `fill()`, once the whole state is built, field by field in form order (a field hidden in the form is
     * skipped). The closure gets by name `$state` (the field's form value), `$get`, `$set`, `$record` (null on a create
     * form and a page form), `$operation` and `$context`; what it returns is ignored. Where Filament calls
     * `$component->state(…)`, the field sets its own value with `$set('<its name>', …)`. Unlike `formatStateUsing()`
     * (one stored value to its form value), it sees and may change the whole state.
     */
    public function afterStateHydrated(?Closure $callback): static
    {
        $this->afterStateHydratedCallback = $callback;

        return $this;
    }

    /**
     * Runs before the form's stored values are taken (Filament's name): after validation, at the start of
     * `Form::dehydrate()` (a page's `getState()`, a resource's save), for each field that takes its value from the form
     * (not disabled nor hidden) and whose value the state holds. It gets by name `$state`, `$get`, `$set` over the
     * validated state, `$record`, `$operation` and `$context`; a value it sets is then dehydrated by its field as usual
     * (`dehydrated()`, `dehydrateStateUsing()`, `toStorage()`) and, being the developer's code and not the request's,
     * not validated again.
     */
    public function beforeStateDehydrated(?Closure $callback): static
    {
        $this->beforeStateDehydratedCallback = $callback;

        return $this;
    }

    /**
     * Runs on the server each time Livewire updates the field's state (Filament's name), live (`live()`) or deferred
     * (with the next request that carries the change). It gets by name `$state` (the field's new form value; a
     * `translatable()` field's whole map), `$old` (the one before), `$get`, `$set` over the component's `data`,
     * `$record`, `$operation` and `$context`: `->live(onBlur: true)->afterStateUpdated(fn (?string $state, Set $set)
     * => $set('slug', Str::slug($state ?? '')))`. Not run for a hidden or disabled field, nor in a read-only form.
     */
    public function afterStateUpdated(?Closure $callback): static
    {
        $this->afterStateUpdatedCallback = $callback;

        return $this;
    }

    /**
     * Sends a change of the field's value to the server at once (Filament's name), so `afterStateUpdated()` runs and
     * the form re-renders with what it set: after a pause of `$debounce` (milliseconds, or `'500ms'`, `'1s'`; 150 by
     * default) or, with `$onBlur`, when the focus leaves the field. Every pending change of the form goes with it. One
     * request per change: use it where the form needs the server's answer while it is being filled.
     *
     * @throws InvalidArgumentException for a debounce that is no duration
     */
    public function live(bool $onBlur = false, int|string|null $debounce = null): static
    {
        $this->isLive = true;
        $this->isLiveOnBlur = $onBlur;
        $this->liveDebounce = $debounce === null ? 150 : self::milliseconds($debounce, $this->name);

        return $this;
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function milliseconds(int|string $debounce, string $name): int
    {
        if (is_int($debounce) && $debounce >= 0) {
            return $debounce;
        }

        if (is_string($debounce) && preg_match('/^\s*(\d+)\s*(ms|s)?\s*$/', $debounce, $match) === 1) {
            return (int) $match[1] * (($match[2] ?? '') === 's' ? 1000 : 1);
        }

        throw new InvalidArgumentException("The field [{$name}]'s live() debounce [{$debounce}] is no duration: give milliseconds (500) or a string such as '500ms' or '1s'.");
    }

    /**
     * The state hooks the field declares, by their method's name, in the order they are listed in messages.
     *
     * @return list<string>
     */
    public function declaredStateHooks(): array
    {
        return array_keys(array_filter([
            'afterStateHydrated()' => $this->afterStateHydratedCallback !== null,
            'beforeStateDehydrated()' => $this->beforeStateDehydratedCallback !== null,
            'live()' => $this->isLive,
            'afterStateUpdated()' => $this->afterStateUpdatedCallback !== null,
        ]));
    }

    /**
     * Calls `afterStateHydrated()` with `$get`/`$set` over the state being filled.
     *
     * @param  array<array-key, mixed>  $state
     */
    public function callAfterStateHydrated(array &$state, ?Model $record = null, ?FormContext $context = null): void
    {
        if ($this->afterStateHydratedCallback !== null) {
            $this->callStateHook($this->afterStateHydratedCallback, $state, [], $record, $context);
        }
    }

    /**
     * Calls `beforeStateDehydrated()` with `$get`/`$set` over the state being dehydrated.
     *
     * @param  array<array-key, mixed>  $state
     */
    public function callBeforeStateDehydrated(array &$state, ?Model $record = null, ?FormContext $context = null): void
    {
        if ($this->beforeStateDehydratedCallback !== null) {
            $this->callStateHook($this->beforeStateDehydratedCallback, $state, [], $record, $context);
        }
    }

    /**
     * Calls `afterStateUpdated()` with the value before the update and `$get`/`$set` over the component's state.
     *
     * @param  array<array-key, mixed>  $state
     */
    public function callAfterStateUpdated(array &$state, mixed $old, ?Model $record = null, ?FormContext $context = null): void
    {
        if ($this->afterStateUpdatedCallback !== null) {
            $this->callStateHook($this->afterStateUpdatedCallback, $state, ['old' => $old], $record, $context);
        }
    }

    /**
     * @param  array<array-key, mixed>  $state
     * @param  array<string, mixed>  $extra  given right after `$state`
     */
    private function callStateHook(Closure $callback, array &$state, array $extra, ?Model $record, ?FormContext $context): void
    {
        // a field's `HasJsVisibility::$stateAliases`
        $aliases = $this->stateAliases;
        $get = new Get($state, $aliases);

        $set = new Set($state, $aliases);

        Evaluator::evaluate($callback, [
            'state' => $get($this->name),
            ...$extra,
            'get' => $get,
            'set' => $set,
            'record' => $record,
            'operation' => self::operation($record, $context),
            'context' => $context,
        ], [Get::class => $get, Set::class => $set]);
    }

    /**
     * The Alpine `x-init` of a `live()` field's wrapper, which sends the pending updates (`$wire.$commit()`) when the
     * value at the state path (`data.title`; a `translatable()` field's whole map) changes in the browser: after the
     * debounce, or on `focusout` of the wrapper with `onBlur` (not while the focus moves inside it, between a
     * translatable field's languages). A change is one only while the browser's value differs from the server's
     * (Livewire's canonical state): a value the server's response brought (a hook that set this field) equals it, so
     * it is never sent back, and a value typed and undone before the pause sends nothing. Null for a field that is not
     * live. One watcher (or listener), set up when the field is drawn; a morph keeps it. `void`, as Alpine calls a
     * function an `x-init` expression gives.
     */
    public function xLive(string $statePath): ?string
    {
        if (! $this->isLive) {
            return null;
        }

        $path = Js::from($statePath)->toHtml();
        $changed = 'const changed = () => { '
            .'const read = (data) => JSON.stringify('.$path.'.split(\'.\').reduce((value, key) => value?.[key], data) ?? null); '
            .'return read($wire.__instance.canonical) !== read($wire.__instance.ephemeral); }; ';

        if ($this->isLiveOnBlur) {
            return 'void (() => { '.$changed
                .'$el.addEventListener(\'focusout\', (event) => { if (! $el.contains(event.relatedTarget) && changed()) $wire.$commit(); }); })()';
        }

        return 'void (() => { '.$changed.'let timer = null; '
            .'$wire.$watch('.$path.', () => { if (! changed()) return; clearTimeout(timer); '
            .'timer = setTimeout(() => { if (changed()) $wire.$commit(); }, '.$this->liveDebounce.'); }); })()';
    }
}
