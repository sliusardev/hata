<?php

namespace Hata\Actions\Concerns;

use Closure;
use Hata\Actions\Action;
use Hata\Contracts\HataUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Whether an action is shown and may run: `visible()`, `hidden()`, `disabled()`, the site's `authorize()` and Hata's guard of a built-in.
 *
 * @mixin Action
 */
trait CanBeAuthorized
{
    protected bool $belongsToTrash = false;

    protected bool|Closure $isVisible = true;

    protected bool|Closure $isHidden = false;

    protected bool|Closure $isDisabled = false;

    protected string|Closure|null $authorization = null;

    /**
     * Hata's own permission of a built-in, checked besides (never replaced by) `authorize()`.
     */
    protected ?Closure $guard = null;

    private ?string $staleNotificationTitle = null;

    public function visible(bool|Closure $condition = true): static
    {
        $this->isVisible = $condition;

        return $this;
    }

    public function hidden(bool|Closure $condition = true): static
    {
        $this->isHidden = $condition;

        return $this;
    }

    /**
     * Drawn, but not clickable, and refused when called.
     */
    public function disabled(bool|Closure $condition = true): static
    {
        $this->isDisabled = $condition;

        return $this;
    }

    /**
     * An ability checked through the Gate against the record (or for the user, where there is none), or a closure
     * returning whether the user may.
     */
    public function authorize(string|Closure|null $ability): static
    {
        $this->authorization = $ability;

        return $this;
    }

    /**
     * Hata's own permission of a built-in: it holds besides whatever the site's `authorize()` says, so a site's
     * closure that calls `authorize()` narrows the action, never widens it.
     *
     * @internal Hata's built-in actions
     */
    public function guard(?Closure $guard): static
    {
        $this->guard = $guard;

        return $this;
    }

    /**
     * Marks one of Hata's trash built-ins (restore, delete for good, empty the trash): only such an action is drawn
     * or run on a trash tab, so a site's or a module's action never shows there.
     *
     * @internal Hata's built-in actions
     */
    public function belongsToTrash(bool $condition = true): static
    {
        $this->belongsToTrash = $condition;

        return $this;
    }

    /**
     * Takes the guard and the trash mark of the action it replaces (an override map's closure that returned another
     * action).
     *
     * @internal the override maps
     */
    public function guardLike(Action $action): static
    {
        $this->belongsToTrash = $this->belongsToTrash || $action->belongsToTrash;

        if ($action !== $this && $action->guard !== null) {
            $own = $this->guard;
            $theirs = $action->guard;
            $this->guard = $own === null ? $theirs : fn (): bool => $this->evaluate($theirs) && $this->evaluate($own);
        }

        return $this;
    }

    /**
     * What to say when the action has gone hidden between the page's drawing and the press (the record moved on), in
     * place of a 403: a warning toast with this title, and the page reads the record again. A translation key or a plain
     * string. An action the user may not take, or a disabled one, is still refused.
     */
    public function staleNotificationTitle(?string $title): static
    {
        $this->staleNotificationTitle = $title;

        return $this;
    }

    public function getStaleNotificationTitle(): ?string
    {
        return $this->staleNotificationTitle;
    }

    /**
     * Whether it is shown: `visible()` and not `hidden()`; on a trash tab only Hata's trash built-ins are.
     */
    public function isHidden(): bool
    {
        if (! $this->belongsToTrash && ($this->context?->isTrash() ?? false)) {
            return true;
        }

        return ! $this->evaluate($this->isVisible) || (bool) $this->evaluate($this->isHidden);
    }

    public function isDisabled(): bool
    {
        return (bool) $this->evaluate($this->isDisabled);
    }

    /**
     * Whether the signed-in user may: Hata's guard, then the site's `authorize()`.
     */
    public function isAuthorized(): bool
    {
        if ($this->guard !== null && ! $this->evaluate($this->guard)) {
            return false;
        }

        if ($this->authorization instanceof Closure) {
            return (bool) $this->evaluate($this->authorization);
        }

        if (is_string($this->authorization)) {
            $user = $this->user();

            return $user !== null && ($this->record !== null
                ? Gate::forUser($user)->allows($this->authorization, $this->record)
                : Gate::forUser($user)->allows($this->authorization));
        }

        return true;
    }

    /**
     * Whether it is drawn for the record it is given: shown and allowed (a disabled one is drawn, not clickable).
     */
    public function isVisibleForUser(): bool
    {
        return ! $this->isHidden() && $this->isAuthorized();
    }

    private function user(): ?HataUser
    {
        $user = Auth::user();

        return $user instanceof HataUser ? $user : null;
    }
}
