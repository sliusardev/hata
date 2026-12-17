<?php

namespace Hata\Resources\RelationManagers;

use Hata\Contracts\HataUser;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use LogicException;

/**
 * The related resource's base query laid over a query of the related model: what a relation manager lists, counts and
 * acts on is the relation's records that the related resource reaches. The base is the resource's `recordQuery()` (a
 * group's over the members the user may view) with its global scopes applied; its where constraints are merged into
 * one nested group (an `or` in them never widens the relation), and the target query drops its own global scopes, which
 * the base already holds as constraints. A base that narrows by what a where group cannot carry (a join, a union, a
 * grouping) is refused at first use rather than silently widened.
 *
 * In a count on the parent (`withCount()`) of a self-relation Laravel aliases the related table
 * (`fixture_makers as laravel_reserved_0`): the base's constraints qualified by the table are then requalified by the
 * alias, so they bind to the counted rows, not to the parent's. A raw where keeps what it says.
 *
 * Built per manager instance; the base is read once (code only, no query).
 *
 * @internal
 */
final class RelationQuery
{
    /**
     * The base with its scopes applied, once read.
     *
     * @var Builder<Model>|null
     */
    private ?Builder $applied = null;

    public function __construct(
        private readonly Resource $related,
        private readonly HataUser $user,
        private readonly string $manager,
    ) {}

    /**
     * The base's eager loads, for the manager's list.
     *
     * @return array<string, mixed>
     */
    public function eagerLoads(): array
    {
        return $this->base()->getEagerLoads();
    }

    /**
     * The query narrowed to what the related resource reaches.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function constrain(Builder $query): Builder
    {
        $base = $this->applied();
        $wheres = $base->getQuery()->wheres;
        $table = $base->getModel()->getTable();
        $alias = self::aliasOf($query->getQuery(), $table);

        if ($wheres === []) {
            return $query->withoutGlobalScopes();
        }

        $source = $base->getQuery()->cloneWithout([]);

        if ($alias !== null) {
            $source->wheres = self::requalify($wheres, $table, $alias);
        }

        $query->withoutGlobalScopes();
        // grouped: an `or` in the resource's query never widens the relation's
        $query->getQuery()->addNestedWhereQuery($source);

        return $query;
    }

    /**
     * The base with its global scopes applied; refused when it narrows by more than where constraints.
     *
     * @return Builder<Model>
     */
    private function applied(): Builder
    {
        if ($this->applied !== null) {
            return $this->applied;
        }

        $applied = $this->base()->applyScopes();
        $query = $applied->getQuery();
        $what = match (true) {
            ! empty($query->joins) => 'a join',
            ! empty($query->unions) => 'a union',
            ! empty($query->groups) || ! empty($query->havings) => 'a grouping',
            default => null,
        };

        if ($what !== null) {
            throw new LogicException("The relation manager [{$this->manager}] cannot narrow its records by the related resource [{$this->related->key()}]: its getEloquentQuery() narrows by {$what}, which a relation's query cannot carry. Narrow it with where constraints, or narrow the manager with modifyQueryUsing().");
        }

        return $this->applied = $applied;
    }

    /**
     * @return Builder<Model>
     */
    private function base(): Builder
    {
        return $this->related instanceof ResourceGroup
            ? $this->related->membersQuery($this->related->allowedMembers('view', $this->user))
            : $this->related->recordQuery();
    }

    /**
     * The alias the target query gives the related table (`fixture_makers as laravel_reserved_0`), or null.
     */
    private static function aliasOf(QueryBuilder $query, string $table): ?string
    {
        $from = $query->from;

        if (! is_string($from) || preg_match('/\A'.preg_quote($table, '/').'\s+as\s+(\S+)\z/i', $from, $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    /**
     * The wheres with a column qualified by the table qualified by the alias instead, nested groups included.
     *
     * @param  array<int, array<string, mixed>>  $wheres
     * @return array<int, array<string, mixed>>
     */
    private static function requalify(array $wheres, string $table, string $alias): array
    {
        $prefix = $table.'.';
        $swap = fn (mixed $column): mixed => is_string($column) && str_starts_with($column, $prefix) ? $alias.'.'.substr($column, strlen($prefix)) : $column;

        foreach ($wheres as $index => $where) {
            foreach (['column', 'first', 'second'] as $key) {
                if (isset($where[$key]) && ! $where[$key] instanceof Expression) {
                    $where[$key] = $swap($where[$key]);
                }
            }

            if (($where['type'] ?? null) === 'Nested' && ($where['query'] ?? null) instanceof QueryBuilder) {
                $nested = clone $where['query'];
                $nested->wheres = self::requalify($nested->wheres, $table, $alias);
                $where['query'] = $nested;
            }

            $wheres[$index] = $where;
        }

        return $wheres;
    }
}
