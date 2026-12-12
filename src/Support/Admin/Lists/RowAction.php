<?php

namespace Hata\Support\Admin\Lists;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\HasChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use ReflectionFunction;

/**
 * One item of a list's "⋮" menu, after Hata's own, behind a separator. Made with `link()` or `handler()`.
 *
 * `$label` is a translation key or a plain string. A link's `$url` is a `Closure(Model, ListContext): string` (a
 * closure that takes the record alone works too); a handler is the name of a class the container resolves and calls
 * as `__invoke(Model, HataUser, ListContext): ?string` (the context may be left out of the signature), the returned
 * text being shown as a success toast (null: none); it refuses by throwing `ProtectedActionException` (or a
 * `ValidationException`), whose message is shown as a danger toast. `requiresConfirmation()` (Filament's name) makes the
 * action ask first in the list's shared dialog, with `$modalDescription` (a translation key or text) as its question,
 * else a general one. `$visibleIn` is a `Closure(ListContext): bool`; without it the
 * action is not shown in the trash. `$permission` is checked per record: a string ability goes through
 * `Gate::forUser($user)->allows($ability, $record)`, a `Closure(HataUser, Model, ListContext): bool` is called once
 * per row, so it must not query (use eager-loaded data). `$view` (or `view()`, Filament's name) draws the item with a
 * view of the site's instead of Hata's menu item, given `record`, `context` and `action`; it is drawn only where
 * `allows()` lets the action through, and may draw nothing.
 *
 * A record action declared in code (`Hata\Tables\Actions\Action`, a page's or a resource's `recordActions()`) adds
 * what Filament's actions have: `$action`, an in-process handler `Closure(Model, HataUser, ListContext): mixed` beside
 * the handler class; `$visible`/`$hidden`, `Closure(Model): bool` checked per record after the permission; `$display`,
 * `menu` (the "⋮" menu, decision 35) or drawn inline in the row's last cell (`button`, `link`, `icon`); `$color`
 * (`primary`, `danger`); the dialog's `$modalHeading` and `$modalSubmitActionLabel` (translation keys or text) and a
 * `$modalDescription` that may be a `Closure(Model): string`. `$ownerClass` names the page class the action was
 * declared on: its non-static closures (`action`, `visible`, `hidden`, `url`, `modalDescription`) are rebound to the
 * live page serving the request (`bound()`), so `$this` is that component and not the instance the registry keeps.
 *
 * The tail options (`visibleIn`, `permission`, `order`, …) are best given as named arguments.
 */
final readonly class RowAction implements Entry
{
    use HasChanges;

    /**
     * @param  (Closure(Model, ListContext): string)|null  $url
     * @param  class-string|null  $handler
     * @param  (Closure(ListContext): bool)|null  $visibleIn
     * @param  string|Closure(HataUser, Model, ListContext): bool|null  $permission
     * @param  string|(Closure(Model): string)|null  $modalDescription
     * @param  (Closure(Model, HataUser, ListContext): mixed)|null  $action
     * @param  (Closure(Model): bool)|null  $visible
     * @param  (Closure(Model): bool)|null  $hidden
     * @param  string  $display  `menu`, `button`, `link` or `icon` (checked when the action registers)
     * @param  string|null  $color  `primary` or `danger` (checked when the action registers)
     * @param  class-string|null  $ownerClass
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public ?Closure $url = null,
        public ?string $handler = null,
        public ?Closure $visibleIn = null,
        public string|Closure|null $permission = null,
        public int $order = 100,
        public bool $newTab = false,
        public bool $danger = false,
        public bool $requiresConfirmation = false,
        public string|Closure|null $modalDescription = null,
        public ?string $view = null,
        public ?Closure $action = null,
        public ?Closure $visible = null,
        public ?Closure $hidden = null,
        public string $display = 'menu',
        public ?string $color = null,
        public ?string $modalHeading = null,
        public ?string $modalSubmitActionLabel = null,
        public ?string $ownerClass = null,
    ) {}

    /**
     * An item that links to an address worked out from the row's record.
     *
     * @param  Closure(Model, ListContext): string  $url
     * @param  (Closure(ListContext): bool)|null  $visibleIn
     * @param  string|Closure(HataUser, Model, ListContext): bool|null  $permission
     */
    public static function link(string $key, string $label, string $icon, Closure $url, ?Closure $visibleIn = null, string|Closure|null $permission = null, int $order = 100, bool $newTab = false): self
    {
        return new self(key: $key, label: $label, icon: $icon, url: $url, visibleIn: $visibleIn, permission: $permission, order: $order, newTab: $newTab);
    }

    /**
     * An item that runs a handler class on the row's record.
     *
     * @param  class-string  $handler
     * @param  (Closure(ListContext): bool)|null  $visibleIn
     * @param  string|Closure(HataUser, Model, ListContext): bool|null  $permission
     */
    public static function handler(string $key, string $label, string $icon, string $handler, ?Closure $visibleIn = null, string|Closure|null $permission = null, int $order = 100, bool $danger = false): self
    {
        return new self(key: $key, label: $label, icon: $icon, handler: $handler, visibleIn: $visibleIn, permission: $permission, order: $order, danger: $danger);
    }

    /**
     * A copy that asks first in the list's shared dialog, with the question (a translation key or text; a general one
     * when none is given or set).
     */
    public function requiresConfirmation(?string $modalDescription = null): self
    {
        return $this->with(requiresConfirmation: true, modalDescription: $modalDescription ?? $this->modalDescription);
    }

    /**
     * A copy whose dialog asks this question (a translation key or text). A description implies the confirmation:
     * an action given one always asks first, as the `confirm` text before it did.
     */
    public function modalDescription(string $description): self
    {
        return $this->requiresConfirmation($description);
    }

    /**
     * Whether the action asks before it runs: `requiresConfirmation()` or a `modalDescription` (a description implies
     * the confirmation).
     */
    public function isConfirmationRequired(): bool
    {
        return $this->requiresConfirmation || $this->modalDescription !== null;
    }

    /**
     * A copy drawn by the view (with `record`, `context` and `action`) instead of Hata's menu item.
     */
    public function view(string $view): self
    {
        return $this->with(view: $view);
    }

    public function isLink(): bool
    {
        return $this->url !== null;
    }

    /**
     * Whether the action is drawn in the row itself (`button`, `link`, `icon`) rather than in the "⋮" menu.
     */
    public function isInline(): bool
    {
        return $this->display !== 'menu';
    }

    /**
     * Whether the user may take this action on this record, in the list the context names (passed to a permission
     * closure as its last argument): the permission, then `visible` and `hidden`, evaluated for the live page `$live`
     * serving the request (`bound()`).
     */
    public function allows(HataUser $user, Model $record, ListContext $context, ?object $live = null): bool
    {
        if ($this->permission instanceof Closure) {
            if (! ($this->permission)($user, $record, $context)) {
                return false;
            }
        } elseif ($this->permission !== null && ! Gate::forUser($user)->allows($this->permission, $record)) {
            return false;
        }

        if ($this->visible !== null && ! $this->bound($this->visible, $live)($record)) {
            return false;
        }

        return $this->hidden === null || ! $this->bound($this->hidden, $live)($record);
    }

    /**
     * The address of a link action for this record (its closure bound to the live page).
     */
    public function urlFor(Model $record, ListContext $context, ?object $live = null): string
    {
        return $this->url === null ? '' : (string) $this->bound($this->url, $live)($record, $context);
    }

    /**
     * The closure with `$this` rebound to the live page serving the request, when the action was declared on that
     * page's class (`$ownerClass`) and the closure is not static; else as it is (a resource's closures keep the
     * `Resource`, a module's its own `$this`).
     *
     * @template TClosure of Closure
     *
     * @param  TClosure  $closure
     * @return TClosure
     */
    public function bound(Closure $closure, ?object $live): Closure
    {
        if ($this->ownerClass === null || ! $live instanceof $this->ownerClass || (new ReflectionFunction($closure))->getClosureThis() === null) {
            return $closure;
        }

        // The closure keeps the scope it was declared in (a base page's private helpers stay reachable).
        /** @var TClosure */
        return $closure->bindTo($live) ?? $closure;
    }
}
