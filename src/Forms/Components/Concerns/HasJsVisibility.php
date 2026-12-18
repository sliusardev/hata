<?php

namespace Hata\Forms\Components\Concerns;

use Hata\Forms\Form;
use Hata\Forms\StatePath;

/**
 * `visibleJs()` and `hiddenJs()` (Filament 4's names) of a field and a `Section`: a JavaScript expression the browser
 * evaluates to show or hide the field's wrapper (the section's card), as Alpine's `x-show`, with `$get('name')` reading
 * the form's current state (`$wire.data`; a dotted path reads deeper, `$get('site_description.en')`). Typing into the
 * form sends no request for it. On the server nothing changes: the field stays in the form, filled, validated and
 * saved; a requirement that depends on another field goes through the rules (`required_if:data.mail_mailer,smtp`).
 * Inside a content type `$get('phone')` reads the type's own field where the form keeps it (`data.fields.phone`):
 * the type gives its components `stateAliases()` (`StatePath`).
 */
trait HasJsVisibility
{
    /**
     * The expression that shows the component while true (`visibleJs()`), or null.
     */
    public ?string $visibleJs = null;

    /**
     * The expression that hides the component while true (`hiddenJs()`), or null.
     */
    public ?string $hiddenJs = null;

    /**
     * The first segments `$get`/`$set` read under another key (`['phone' => 'fields']`), set by a content type on its
     * own components (`StatePath`); none elsewhere.
     *
     * @var array<string, string>
     */
    public array $stateAliases = [];

    /**
     * Shows the component only while the JavaScript expression is true in the browser:
     * `->visibleJs(<<<'JS' $get('mail_mailer') === 'smtp' JS)`. The expression is the developer's code, printed into
     * the page as it is: never build it from what a user typed.
     */
    public function visibleJs(?string $condition): static
    {
        $this->visibleJs = self::filledCondition($condition);

        return $this;
    }

    /**
     * Hides the component while the JavaScript expression is true in the browser (the opposite of `visibleJs()`).
     */
    public function hiddenJs(?string $condition): static
    {
        $this->hiddenJs = self::filledCondition($condition);

        return $this;
    }

    /**
     * Sets the aliases of `$get`/`$set` paths (`StatePath`): a content type's own fields by the names it declares them.
     *
     * @internal set by `ContentType::form()`
     *
     * @param  array<string, string>  $aliases
     */
    public function stateAliases(array $aliases): static
    {
        $this->stateAliases = $aliases;

        return $this;
    }

    /**
     * Whether `visibleJs()` or `hiddenJs()` was given an expression.
     */
    public function declaresJsVisibility(): bool
    {
        return $this->visibleJs !== null || $this->hiddenJs !== null;
    }

    /**
     * The Alpine `x-show` expression of the component, or null when it has none: both conditions joined, each run
     * with `$get` reading the form's state under `$root` (`data`, or an action's `mountedActionsData.0`; one property
     * read per path segment, no request).
     */
    public function xShow(string $root = Form::STATE_PATH): ?string
    {
        $parts = [];

        if ($this->visibleJs !== null) {
            $parts[] = "({$this->visibleJs})";
        }

        if ($this->hiddenJs !== null) {
            $parts[] = "!({$this->hiddenJs})";
        }

        if ($parts === []) {
            return null;
        }

        return '(($get) => '.implode(' && ', $parts).')('.StatePath::jsGet($this->stateAliases, $root).')';
    }

    private static function filledCondition(?string $condition): ?string
    {
        return $condition === null || trim($condition) === '' ? null : trim($condition);
    }
}
