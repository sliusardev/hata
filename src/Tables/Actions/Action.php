<?php

namespace Hata\Tables\Actions;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Pages\Page;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\RowAction;
use Hata\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * An action on one record of a page's, a resource's or a table widget's table, declared in its `recordActions()` with Filament's names:
 * `Action::make('activate')->button()->color('primary')->requiresConfirmation()->action(fn (Model $record) => …)`.
 *
 * It either links (`url()`, `openUrlInNewTab()`) or runs (`action()`): the closure gets the record (and the user and
 * the list's context after it) and may return a text (a success toast) or a redirect, or throw
 * `ProtectedActionException`/`ValidationException` (a danger toast). On a page or a table widget, its closures run
 * with `$this` the live component serving the request. `visible()`/`hidden()` take `Closure(Model): bool`, `authorize()` an ability checked
 * against the record (`Gate`) or a `Closure(Model, HataUser): bool`. It goes into the "⋮" menu (decision 35) unless
 * it is drawn inline with `button()`, `link()` or `iconButton()`.
 *
 * The registries compile it once, when the page or resource registers (a table widget's on its first use,
 * `toRowAction()`), into the row actions of the owner's target, so a module changes or removes it with
 * `Hata::rowActions('pages.<key>')` (`widgets.<key>`) by its name. A table widget's action without `label()` is named
 * by its name, as Filament does (`archive` → "Archive").
 */
final class Action
{
    private ?string $label = null;

    private ?string $icon = null;

    /**
     * @var 'primary'|'danger'|null
     */
    private ?string $color = null;

    private ?Closure $url = null;

    private bool $newTab = false;

    private ?Closure $action = null;

    private bool $requiresConfirmation = false;

    private ?string $modalHeading = null;

    private string|Closure|null $modalDescription = null;

    private ?string $modalSubmitActionLabel = null;

    private ?Closure $visible = null;

    private ?Closure $hidden = null;

    private string|Closure|null $authorize = null;

    /**
     * Hata's own permission of an automatic action, checked besides (never replaced by) `authorize()`.
     */
    private ?Closure $guard = null;

    /**
     * @var 'menu'|'button'|'link'|'icon'
     */
    private string $display = 'menu';

    private bool $header = false;

    private ?Closure $visibleIn = null;

    private function __construct(public readonly string $name) {}

    public static function make(string $name): self
    {
        return new self($name);
    }

    /**
     * A translation key or a plain string; by default the site's `hata_pages.<key>.actions.<name>` (on a resource's
     * table `hata_resources.<key>.actions.<name>`).
     */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * `primary` or `danger`; null (the default) is neutral.
     */
    public function color(?string $color): self
    {
        if (! in_array($color, [null, 'primary', 'danger'], true)) {
            throw new InvalidArgumentException("The record action [{$this->name}] takes the color primary or danger, [{$color}] given.");
        }

        $this->color = $color;

        return $this;
    }

    /**
     * @param  Closure(Model): ?string  $url
     */
    public function url(Closure $url): self
    {
        $this->url = $url;

        return $this;
    }

    public function openUrlInNewTab(bool $condition = true): self
    {
        $this->newTab = $condition;

        return $this;
    }

    /**
     * @param  Closure(Model, HataUser, ListContext): mixed  $action
     */
    public function action(Closure $action): self
    {
        $this->action = $action;

        return $this;
    }

    public function requiresConfirmation(bool $condition = true): self
    {
        $this->requiresConfirmation = $condition;

        return $this;
    }

    public function modalHeading(string $heading): self
    {
        $this->modalHeading = $heading;

        return $this;
    }

    /**
     * The dialog's question: a translation key or text (with `:title`, the record's), or a `Closure(Model): string`.
     *
     * @param  string|Closure(Model): string  $description
     */
    public function modalDescription(string|Closure $description): self
    {
        $this->modalDescription = $description;

        return $this;
    }

    public function modalSubmitActionLabel(string $label): self
    {
        $this->modalSubmitActionLabel = $label;

        return $this;
    }

    /**
     * @param  Closure(Model): bool  $condition
     */
    public function visible(Closure $condition): self
    {
        $this->visible = $condition;

        return $this;
    }

    /**
     * @param  Closure(Model): bool  $condition
     */
    public function hidden(Closure $condition): self
    {
        $this->hidden = $condition;

        return $this;
    }

    /**
     * An ability checked against the record (`Gate::allows($ability, $record)`), or a `Closure(Model, HataUser): bool`.
     *
     * @param  string|Closure(Model, HataUser): bool  $ability
     */
    public function authorize(string|Closure $ability): self
    {
        $this->authorize = $ability;

        return $this;
    }

    /**
     * Hata's own permission of an automatic action (`Closure(Model, HataUser): bool`): it holds besides whatever the
     * site's `authorize()` says, so a map closure that calls `authorize()` narrows the action, never widens it.
     *
     * @internal a relation manager's automatic actions
     *
     * @param  Closure(Model, HataUser): bool  $guard
     */
    public function guard(Closure $guard): self
    {
        $this->guard = $guard;

        return $this;
    }

    /**
     * Takes the guard of the automatic action it replaces.
     *
     * @internal a relation manager's map closures
     */
    public function guardLike(self $action): self
    {
        if ($action !== $this && $action->guard !== null) {
            $own = $this->guard;
            $theirs = $action->guard;
            $this->guard = $own === null ? $theirs : fn (mixed ...$arguments): bool => $theirs(...$arguments) && $own(...$arguments);
        }

        return $this;
    }

    /**
     * Drawn inline as a small button, before the "⋮" menu.
     */
    public function button(): self
    {
        $this->display = 'button';

        return $this;
    }

    /**
     * Drawn inline as a quiet text button.
     */
    public function link(): self
    {
        $this->display = 'link';

        return $this;
    }

    /**
     * Drawn inline as an icon alone (it needs `icon()`), labelled for screen readers.
     */
    public function iconButton(): self
    {
        $this->display = 'icon';

        return $this;
    }

    /**
     * A header action of a relation manager (Hata's name: Filament lists them in `headerActions()`): drawn as a button
     * over the manager's table, not on a row; its `visible()`, `hidden()` and `authorize()` closures receive the
     * parent record. Only a relation manager's `actions()` takes one.
     */
    public function header(bool $condition = true): self
    {
        $this->header = $condition;

        return $this;
    }

    public function isHeader(): bool
    {
        return $this->header;
    }

    /**
     * The views of the list it shows in (`Closure(ListContext): bool`); by default every view but the trash.
     *
     * @internal Hata's automatic actions of a manager's trash tab
     *
     * @param  Closure(ListContext): bool  $visibleIn
     */
    public function visibleIn(Closure $visibleIn): self
    {
        $this->visibleIn = $visibleIn;

        return $this;
    }

    /**
     * The action as the row action registry holds it, under the owner's target, at this order.
     *
     * @throws InvalidArgumentException when it neither links nor runs, does both, is an icon button without an icon,
     *                                  or is a header action outside a relation manager
     */
    public function toRowAction(Page|Resource|TableWidget|RelationManager $owner, int $order): RowAction
    {
        $where = 'The record action ['.$this->name.'] of ['.$owner::class.']';

        if ($this->header && ! $owner instanceof RelationManager) {
            throw new InvalidArgumentException("{$where} is a header() action: only a relation manager's actions() has a header. Remove header().");
        }

        if (($this->url === null) === ($this->action === null)) {
            throw new InvalidArgumentException("{$where} needs either url() or action(), not both or neither.");
        }

        if ($this->display === 'icon' && $this->icon === null) {
            throw new InvalidArgumentException("{$where} is an iconButton() without an icon().");
        }

        return new RowAction(
            key: $this->name,
            label: $this->label ?? match (true) {
                $owner instanceof TableWidget, $owner instanceof RelationManager => Str::headline($this->name),
                $owner instanceof Page => "hata_pages.{$owner->key()}.actions.{$this->name}",
                default => "hata_resources.{$owner->key()}.actions.{$this->name}",
            },
            icon: $this->icon ?? '',
            url: $this->url,
            visibleIn: $this->visibleIn,
            permission: $this->permission(),
            order: $order,
            newTab: $this->newTab,
            danger: $this->color === 'danger',
            requiresConfirmation: $this->requiresConfirmation,
            modalDescription: $this->modalDescription,
            action: $this->action,
            visible: $this->visible,
            hidden: $this->hidden,
            display: $this->display,
            color: $this->color,
            modalHeading: $this->modalHeading,
            modalSubmitActionLabel: $this->modalSubmitActionLabel,
            ownerClass: $owner instanceof Page || $owner instanceof TableWidget ? $owner::class : null,
        );
    }

    /**
     * The row action's permission: the site's `authorize()` (an ability or a closure), and Hata's guard with it.
     *
     * @return string|(Closure(HataUser, Model): bool)|null
     */
    private function permission(): string|Closure|null
    {
        $authorize = $this->authorize;
        $guard = $this->guard;

        if ($guard === null) {
            return $authorize instanceof Closure
                ? fn (HataUser $user, Model $record): bool => (bool) $authorize($record, $user)
                : $authorize;
        }

        return fn (HataUser $user, Model $record): bool => $guard($record, $user) && match (true) {
            $authorize instanceof Closure => (bool) $authorize($record, $user),
            is_string($authorize) => Gate::forUser($user)->allows($authorize, $record),
            default => true,
        };
    }
}
