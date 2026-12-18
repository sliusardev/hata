<?php

namespace Hata\Tables\Actions;

use Closure;
use Hata\Actions\Action as HataAction;
use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A relation manager's action (its `actions()`), as v0.29 declared them: `Action::make('activate')->button()
 * ->requiresConfirmation()->action(fn (Model $record) => …)`, `header()` for one over its table. The manager turns it
 * into a `Hata\Actions\Action` (`toAction()`), which its runner runs; a module changes it with
 * `Hata::recordActions('relations.<key>.<relationship>')` (`headerActions()`) by its name. Its closures get the
 * record (the parent for a header action), then the user and the list's context.
 *
 * @internal until the relation managers declare `Hata\Actions` actions themselves (the next step of the actions
 * release); pages, resources and table widgets declare those already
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

    private bool $belongsToTrash = false;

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
     * Marks one of Hata's automatic trash actions: only such an action shows on a trash tab (`HataAction::belongsToTrash()`).
     *
     * @internal `AutomaticActions`
     */
    public function belongsToTrash(): self
    {
        $this->belongsToTrash = true;

        return $this;
    }

    /**
     * Takes the guard and the trash mark of the automatic action it replaces.
     *
     * @internal a relation manager's map closures
     */
    public function guardLike(self $action): self
    {
        $this->belongsToTrash = $this->belongsToTrash || $action->belongsToTrash;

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
     * The action as the runner runs it (`Hata\Actions\Action`): its closures called as they were (`visible($record)`,
     * `url($record, $context)`, `action($record, $user, $context)`), its permission in the new action's guard.
     *
     * @internal a relation manager's actions, until they are `Hata\Actions` themselves
     *
     * @throws InvalidArgumentException when it neither links nor runs, does both, or is an icon button without an icon
     */
    public function toAction(RelationManager $owner): HataAction
    {
        $where = 'The record action ['.$this->name.'] of ['.$owner::class.']';

        if (($this->url === null) === ($this->action === null)) {
            throw new InvalidArgumentException("{$where} needs either url() or action(), not both or neither.");
        }

        if ($this->display === 'icon' && $this->icon === null) {
            throw new InvalidArgumentException("{$where} is an iconButton() without an icon().");
        }

        $url = $this->url;
        $run = $this->action;
        $description = $this->modalDescription;
        $visible = $this->visible;
        $hidden = $this->hidden;
        $visibleIn = $this->visibleIn;
        $permission = $this->permission();
        $action = HataAction::make(Str::camel($this->name))
            ->belongsToTrash($this->belongsToTrash)
            ->label($this->label ?? Str::headline($this->name))
            ->icon($this->icon)
            ->color($this->color)
            ->visible(static fn (?Model $record, ?ListContext $context): bool => ($visibleIn !== null ? (bool) $visibleIn($context) : ! ($context?->isTrash() ?? false))
                && ($visible === null || ($record !== null && (bool) $visible($record))))
            ->hidden(static fn (?Model $record): bool => $hidden !== null && $record !== null && (bool) $hidden($record))
            ->guard(static fn (?Model $record, ?HataUser $user, ?ListContext $context): bool => $permission === null || ($record !== null && $user !== null && match (true) {
                $permission instanceof Closure => (bool) $permission($user, $record),
                default => Gate::forUser($user)->allows($permission, $record),
            }));

        if ($url !== null) {
            $action->url(static fn (Model $record, ?ListContext $context): string => (string) $url($record, $context), $this->newTab);
        } elseif ($run !== null) {
            $action->action(static fn (Model $record, HataUser $user, ListContext $context): mixed => $run($record, $user, $context));
        }

        if ($this->requiresConfirmation || $description !== null) {
            $action->requiresConfirmation()
                ->modalHeading($this->modalHeading)
                ->modalSubmitActionLabel($this->modalSubmitActionLabel)
                ->modalDescription($description instanceof Closure ? static fn (Model $record): string => (string) $description($record) : $description);
        }

        return match ($this->display) {
            'button' => $action->button(),
            'link' => $action->link(),
            'icon' => $action->iconButton(),
            default => $action,
        };
    }

    /**
     * The action's permission: the site's `authorize()` (an ability or a closure), and Hata's guard with it.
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
