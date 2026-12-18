<?php

namespace Hata\Actions\Concerns;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryState;
use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

/**
 * What Hata's ready actions on a resource's records share: the resource they act for (the base list's, else the
 * list's), the resource that owns a row's record (a group's member), and Hata's permission check on it, which goes
 * into the action's guard (`Action::guard()`), so a site's `authorize()` narrows it, never widens it.
 */
trait ActsOnResourceRecords
{
    protected ?Resource $resource = null;

    /**
     * The resource the action acts for; without one, the list's (`ListContext::$resource`).
     */
    public function resource(?Resource $resource): static
    {
        $this->resource = $resource;

        return $this;
    }

    public function getResource(?ListContext $context = null): ?Resource
    {
        return $this->resource ?? ($context ?? $this->getListContext())?->resource;
    }

    /**
     * The resource that owns the record: the list's own, or a group's member; null when none does.
     */
    public static function ownerOf(?ListContext $context, Model $record, ?Resource $fallback = null): ?Resource
    {
        $resource = $context->resource ?? $fallback;

        try {
            return $resource?->recordResource($record);
        } catch (AuthorizationException) {
            return null;
        }
    }

    /**
     * Hata's permission of a record action: the record's own resource allows the ability. (The closures read the
     * action's resource when they run: it is set after `setUp()`.)
     */
    protected function allowsOnRecord(string $ability): Closure
    {
        return fn (Model $record, HataUser $user, ?ListContext $context): bool => self::ownerOf($context, $record, $this->resource)?->allows($ability, $user, $record) ?? false;
    }

    /**
     * Hata's permission of a bulk or toolbar action: the list's resource allows the ability.
     */
    protected function allowsOnList(string $ability): Closure
    {
        return fn (HataUser $user, ?ListContext $context): bool => ($context->resource ?? $this->resource)?->allows($ability, $user) ?? false;
    }

    /**
     * Not in a trash tab: where Hata's actions on live records show.
     */
    protected static function outsideTrash(): Closure
    {
        return static fn (?ListContext $context): bool => ! ($context?->isTrash() ?? false);
    }

    /**
     * In a trash tab of a resource with a trash: where restore and delete for good show.
     */
    protected function insideTrash(): Closure
    {
        return fn (?ListContext $context): bool => ($context?->isTrash() ?? false) && (($context->resource ?? $this->resource)?->trashes() ?? false);
    }

    protected static function stateOf(Model $record): ?EntryState
    {
        $state = method_exists($record, 'state') ? $record->state() : null;

        return $state instanceof EntryState ? $state : null;
    }
}
