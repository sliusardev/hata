<?php

namespace Hata\Actions\Resources;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Resources\Resource;
use Hata\Support\Resources\TranslationGroup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Moves a record of a resource to another place in the order its list keeps in a column (`Resource::reorderable()`),
 * and numbers the whole list 1, 2, 3 … in that column. On a translatable resource the list is one language's, and a
 * record's number goes to every translation of it, trashed ones too: an order is one for all languages. Needs `edit`
 * on every record listed, since the numbers of all of them may change. The numbers are written without model events and
 * without moving `updated_at`: the records themselves did not change.
 */
class ReorderRecords
{
    /**
     * The longest list put in order by hand: every record of it is read and drawn at once.
     */
    public const int LIMIT = 200;

    /**
     * The records of the list in their order, the key breaking ties: what the user's `recordQuery()` shows, trashed
     * ones left out, in the language given (ignored without translations). At most one over `LIMIT`.
     *
     * @return Collection<int, Model>
     */
    public function records(Resource $resource, ?string $locale): Collection
    {
        $query = $resource->recordQuery();
        $model = $query->getModel();

        return $query
            ->when($resource->isTranslatable(), fn (Builder $query) => $query->where($model->qualifyColumn('locale'), $locale))
            ->reorder($model->qualifyColumn($this->column($resource)))
            ->orderBy($model->getQualifiedKeyName())
            ->limit(self::LIMIT + 1)
            ->get();
    }

    /**
     * Puts the record at the place `$to`, counted from 0; one past an end is that end.
     *
     * @throws AuthorizationException when the user may not edit every record of the list
     * @throws ProtectedActionException when the list no longer holds the record, or is longer than `LIMIT`
     */
    public function handle(HataUser $actor, Resource $resource, ?string $locale, int|string $id, int $to): void
    {
        $listed = $this->records($resource, $locale);

        if ($listed->count() > self::LIMIT) {
            throw ProtectedActionException::because('hata::resources.reorder.too_many', ['max' => self::LIMIT]);
        }

        if (! $listed->contains(fn (Model $record): bool => (string) $record->getKey() === (string) $id)) {
            throw ProtectedActionException::because('hata::resources.reorder.gone');
        }

        if (! $listed->every(fn (Model $record): bool => $resource->allows('edit', $actor, $record))) {
            throw new AuthorizationException;
        }

        $resource->newModel()->getConnection()->transaction(fn () => $this->write($resource, $listed, $id, $to));
    }

    /**
     * @param  Collection<int, Model>  $listed
     */
    private function write(Resource $resource, Collection $listed, int|string $id, int $to): void
    {
        $model = $resource->newModel();
        $column = $this->column($resource);
        // the rows that take one number together: a record with its translations, else the record alone
        $owner = $resource->isTranslatable() ? TranslationGroup::column($model) : $model->getKeyName();

        // in key order, as every save of a group locks it; read under the lock, so the order is as the last move left it
        $rows = $model->newQueryWithoutScopes()
            ->whereIn($owner, $listed->pluck($owner)->all())
            ->orderBy($model->getKeyName())
            ->lockForUpdate()
            ->toBase()
            ->get(array_values(array_unique([$model->getKeyName(), $owner, $column])));

        $keys = array_flip($listed->modelKeys());
        $order = $rows->filter(fn (object $row): bool => isset($keys[$row->{$model->getKeyName()}]))
            ->sortBy([[$column, 'asc'], [$model->getKeyName(), 'asc']])
            ->values();
        $from = $order->search(fn (object $row): bool => (string) $row->{$model->getKeyName()} === (string) $id);

        if ($from === false) {
            throw ProtectedActionException::because('hata::resources.reorder.gone');
        }

        $moved = $order->splice($from, 1);
        $order->splice(max(0, min($to, $order->count())), 0, $moved->all());
        $byOwner = $rows->groupBy($owner);

        foreach ($order->values() as $index => $row) {
            $number = $index + 1;

            if ($byOwner[$row->{$owner}]->contains(fn (object $row): bool => (int) $row->{$column} !== $number)) {
                $model->newQueryWithoutScopes()->where($owner, $row->{$owner})->toBase()->update([$column => $number]);
            }
        }
    }

    private function column(Resource $resource): string
    {
        return $resource->reorderable() ?? throw ProtectedActionException::because('hata::resources.reorder.off');
    }
}
