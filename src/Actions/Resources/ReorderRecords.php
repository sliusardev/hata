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
 * Moves a record of a resource to another place in the order its list keeps in a column (`Resource::reorderable()`).
 * The listed records trade the numbers they have; where two are equal or one is missing, all are numbered 1, 2, 3 …
 * On a translatable resource the list is one language's, and a record's number goes to every translation of it, trashed
 * ones too: an order is one for all languages. Needs `edit` on every record listed, since the numbers of all of them may
 * change. The numbers are written without model events and without moving `updated_at`: the records themselves did not
 * change.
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
     * @throws AuthorizationException when the user may not edit the resource's records
     * @throws ProtectedActionException when the list no longer holds the record, is longer than `LIMIT`, or holds a
     *                                  record the user may not edit
     */
    public function handle(HataUser $actor, Resource $resource, ?string $locale, int|string $id, int $to): void
    {
        if (! $resource->allows('edit', $actor)) {
            throw new AuthorizationException;
        }

        $listed = $this->records($resource, $locale);

        if ($listed->count() > self::LIMIT) {
            throw ProtectedActionException::because('hata::resources.reorder.too_many', ['max' => self::LIMIT]);
        }

        if (! $listed->contains(fn (Model $record): bool => (string) $record->getKey() === (string) $id)) {
            throw ProtectedActionException::because('hata::resources.reorder.gone');
        }

        if (! $listed->every(fn (Model $record): bool => $resource->allows('edit', $actor, $record))) {
            throw ProtectedActionException::because('hata::resources.reorder.fixed');
        }

        $resource->newModel()->getConnection()->transaction(fn () => $this->write($resource, $listed, $id, $to));
    }

    /**
     * The listed records trade places among themselves; what the list does not show (a record without a translation in
     * its language) keeps its place between them.
     *
     * @param  Collection<int, Model>  $listed
     */
    private function write(Resource $resource, Collection $listed, int|string $id, int $to): void
    {
        $model = $resource->newModel();
        $key = $model->getKeyName();
        $column = $this->column($resource);
        // the rows that take one number together: a record with its translations, else the record alone
        $owner = $resource->isTranslatable() ? TranslationGroup::column($model) : $key;

        // every language's records, so an order made in one that lacks some of them does not disturb the others
        $shown = $resource->recordQuery()->toBase()->reorder()->pluck($model->qualifyColumn($owner), $model->getQualifiedKeyName());
        $rows = $model->newQueryWithoutScopes()->whereIn($owner, $shown->unique()->values()->all())->lockForUpdate()->toBase();
        // locked in key order, as every save of a group locks them; then read as the last move left them, in the
        // database's own order, which is the one the list was drawn in (nulls, keys that are strings)
        $rows->clone()->orderBy($key)->pluck($key);
        $rows = $rows->clone()->orderBy($column)->orderBy($key)->get(array_values(array_unique([$key, $owner, $column])));

        $keys = array_flip($listed->modelKeys());
        $order = $rows->filter(fn (object $row): bool => isset($keys[$row->{$key}]))->values();
        $from = $order->search(fn (object $row): bool => (string) $row->{$key} === (string) $id);

        if ($from === false) {
            throw ProtectedActionException::because('hata::resources.reorder.gone');
        }

        $moved = $order->splice($from, 1);
        $order->splice(max(0, min($to, $order->count())), 0, $moved->all());
        $order = $order->pluck($owner)->all();

        $places = $rows->filter(fn (object $row): bool => $shown->has($row->{$key}))->unique($owner)->values();
        $numbers = $this->numbers($places->pluck($column)->all());
        $traded = array_flip($order);
        $byOwner = $rows->groupBy($owner);

        foreach ($places as $index => $row) {
            $group = isset($traded[$row->{$owner}]) ? array_shift($order) : $row->{$owner};
            $number = $numbers[$index];

            if ($byOwner[$group]->contains(fn (object $row): bool => $row->{$column} === null || (int) $row->{$column} !== $number)) {
                $model->newQueryWithoutScopes()->where($owner, $group)->toBase()->update([$column => $number]);
            }
        }
    }

    /**
     * The numbers of the places: those they have while each is greater than the one before, else 1, 2, 3 …
     *
     * @param  array<int, mixed>  $numbers
     * @return array<int, int>
     */
    private function numbers(array $numbers): array
    {
        foreach ($numbers as $index => $number) {
            if ($number === null || ($index > 0 && (int) $number <= (int) $numbers[$index - 1])) {
                return range(1, count($numbers));
            }
        }

        return array_map(intval(...), $numbers);
    }

    private function column(Resource $resource): string
    {
        return $resource->reorderable() ?? throw ProtectedActionException::because('hata::resources.reorder.off');
    }
}
