<?php

namespace Hata\Actions\Contracts;

use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Actions\ActionList;
use Illuminate\Database\Eloquent\Model;

/**
 * A component that runs actions (`Hata\Actions\Concerns\InteractsWithActions`): what its views and the testing helpers
 * read of it.
 */
interface HasActions
{
    /**
     * The mounted actions, the top last.
     *
     * @return list<array{name: string, context: array<string, mixed>, arguments: array<string, mixed>, step: int}>
     */
    public function mountedActionStack(): array;

    /**
     * The action that called `halt()` in this request, or null (`assertActionHalted()`).
     */
    public function haltedActionName(): ?string;

    /**
     * @param  array<string, mixed>  $context
     */
    public function actionsIn(string $placement, array $context = []): ActionList;

    /**
     * @param  array<string, mixed>  $context
     * @return list<Action|ActionGroup>
     */
    public function visibleActionsIn(string $placement, array $context = [], ?Model $record = null): array;

    /**
     * @return array<int, Action>
     */
    public function mountedActionModals(): array;

    /**
     * The record a placement's context names, as the runner finds it (null when none, or it is gone).
     *
     * @param  array<string, mixed>  $context
     */
    public function findActionRecord(array $context): ?Model;
}
