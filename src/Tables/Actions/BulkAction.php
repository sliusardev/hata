<?php

namespace Hata\Tables\Actions;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Support\Admin\Lists\BulkAction as ListBulkAction;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * An action on the selected records of a relation manager's table, declared in its `actions()` with Filament's names:
 * `BulkAction::make('archive')->requiresConfirmation()->action(fn (Collection $records) => …)`. The closure gets the
 * selected records of the manager's view (and the user and the list's context after them) and may return a text (a
 * success toast), or throw `ProtectedActionException`/`ValidationException` (a danger toast). `visible()` takes a
 * `Closure(): bool`, `authorize()` an ability checked for the user (`Gate`) or a `Closure(HataUser): bool`: there is
 * no single record.
 *
 * Compiled into the list's bulk action (`Hata\Support\Admin\Lists\BulkAction`, `toListBulkAction()`), under the
 * manager's target, so a module changes or removes it with `Hata::bulkActions('relations.<key>.<relationship>')`.
 */
final class BulkAction
{
    private ?string $label = null;

    private ?string $icon = null;

    /**
     * @var 'primary'|'danger'|null
     */
    private ?string $color = null;

    private ?Closure $action = null;

    private bool $requiresConfirmation = false;

    private ?string $modalDescription = null;

    private ?Closure $visible = null;

    private string|Closure|null $authorize = null;

    /**
     * Hata's own permission of an automatic action, checked besides (never replaced by) `authorize()`.
     */
    private ?Closure $guard = null;

    private ?Closure $visibleIn = null;

    private function __construct(public readonly string $name) {}

    public static function make(string $name): self
    {
        return new self($name);
    }

    /**
     * A translation key or a plain text; by default the name made readable.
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
     * `danger` makes the action ask first and draws it red; `primary` or null as the bar's others.
     *
     * @throws InvalidArgumentException for another colour
     */
    public function color(?string $color): self
    {
        if ($color !== null && $color !== 'primary' && $color !== 'danger') {
            throw new InvalidArgumentException("The bulk action [{$this->name}] takes the color primary or danger, not [{$color}].");
        }

        $this->color = $color;

        return $this;
    }

    /**
     * @param  Closure(Collection<int, Model>, HataUser, ListContext): mixed  $action
     */
    public function action(Closure $action): self
    {
        $this->action = $action;

        return $this;
    }

    /**
     * Asks first, with the question given (a translation key or a text), else one that counts the selected records.
     */
    public function requiresConfirmation(bool $condition = true, ?string $modalDescription = null): self
    {
        $this->requiresConfirmation = $condition;
        $this->modalDescription = $modalDescription ?? $this->modalDescription;

        return $this;
    }

    /**
     * @param  Closure(): bool  $condition
     */
    public function visible(Closure $condition): self
    {
        $this->visible = $condition;

        return $this;
    }

    /**
     * An ability checked for the user (`Gate::allows($ability)`), or a `Closure(HataUser): bool`.
     *
     * @param  string|Closure(HataUser): bool  $ability
     */
    public function authorize(string|Closure $ability): self
    {
        $this->authorize = $ability;

        return $this;
    }

    /**
     * Hata's own permission of an automatic action (`Closure(HataUser): bool`): it holds besides whatever the site's
     * `authorize()` says, so a map closure that calls `authorize()` narrows the action, never widens it.
     *
     * @internal a relation manager's automatic actions
     *
     * @param  Closure(HataUser): bool  $guard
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
     * The action as the bulk action registry holds it, under the manager's target, at this order.
     *
     * @throws InvalidArgumentException when it has no action
     */
    public function toListBulkAction(RelationManager $owner, int $order): ListBulkAction
    {
        $action = $this->action ?? throw new InvalidArgumentException('The bulk action ['.$this->name.'] of ['.$owner::class.'] needs action().');
        $visible = $this->visible;
        $authorize = $this->authorize;
        $guard = $this->guard;

        return new ListBulkAction(
            key: $this->name,
            label: $this->label ?? Str::headline($this->name),
            icon: $this->icon ?? '',
            handler: null,
            visibleIn: $this->visibleIn,
            permission: function (HataUser $user, ListContext $context) use ($visible, $authorize, $guard): bool {
                if ($visible !== null && ! $visible()) {
                    return false;
                }

                if ($guard !== null && ! $guard($user)) {
                    return false;
                }

                return match (true) {
                    $authorize instanceof Closure => (bool) $authorize($user),
                    is_string($authorize) => Gate::forUser($user)->allows($authorize),
                    default => true,
                };
            },
            order: $order,
            danger: $this->color === 'danger',
            requiresConfirmation: $this->requiresConfirmation,
            modalDescription: $this->modalDescription,
            action: $action,
        );
    }
}
