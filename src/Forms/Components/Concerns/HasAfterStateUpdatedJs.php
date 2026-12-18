<?php

namespace Hata\Forms\Components\Concerns;

use Hata\Forms\Form;
use Hata\Forms\StatePath;
use Illuminate\Support\Js;

/**
 * `afterStateUpdatedJs()` (Filament 5's name and semantics): JavaScript the browser runs each time the field's value changes in the
 * form, with no request. It gets `$state` (the new value), `$old` (the one before), `$get('name')` reading the form's
 * current state (`$wire.data`; a dotted path reads deeper) and `$set('name', value)` writing it there without a
 * request (deferred to the next one, as `wire:model` is). It runs in the scope of the form's Alpine component, so a
 * resource form's helpers are there too (`followSlug($state)`). Nothing changes on the server.
 */
trait HasAfterStateUpdatedJs
{
    /**
     * The JavaScript run after the field's value changes in the browser, or null.
     */
    public ?string $afterStateUpdatedJs = null;

    /**
     * Runs the JavaScript in the browser each time the field's value changes:
     * `->afterStateUpdatedJs(<<<'JS' $set('code', ($state ?? '').toUpperCase()) JS)`. The code is the developer's,
     * printed into the page as it is: never build it from what a user typed.
     */
    public function afterStateUpdatedJs(?string $js): static
    {
        $this->afterStateUpdatedJs = $js === null || trim($js) === '' ? null : trim($js);

        return $this;
    }

    /**
     * The Alpine `x-init` that watches the field's value at the state path (`data.title`) and runs the code, or null
     * when it has none. One watcher, set up when the field is drawn; no request. The call is `void`: `$watch()`
     * returns its unwatch function, and Alpine calls a function an `x-init` expression gives, which would remove the
     * watcher at once.
     */
    public function xAfterStateUpdated(string $statePath, string $root = Form::STATE_PATH): ?string
    {
        if ($this->afterStateUpdatedJs === null) {
            return null;
        }

        $path = Js::from($statePath)->toHtml();
        // a field's `HasJsVisibility::$stateAliases`
        $aliases = $this->stateAliases;
        $setPath = $aliases === [] ? 'path' : '('.StatePath::jsKeys($aliases).')(path).join(\'.\')';

        return 'void $wire.$watch('.$path.', ($state, $old) => { '
            .'const $get = '.StatePath::jsGet($aliases, $root).'; '
            .'const $set = (path, value) => $wire.$set('.Js::from($root.'.')->toHtml().' + '.$setPath.', value, false); '
            .$this->afterStateUpdatedJs.' })';
    }
}
