<?php

namespace Hata\Tables\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The list narrowed to one value of an attribute (`SelectFilter::make('status')->options([...])`), or to the records
 * that belong to one related record (`SelectFilter::make('maker')->relationship('maker', 'name')`, a `belongsTo`, or
 * `SelectFilter::make('roles')->relationship('roles')`, a `belongsToMany`; at most `RELATION_LIMIT` of them, ordered
 * by the title attribute).
 */
class SelectFilter extends Filter
{
    /**
     * The values to choose from: value => label (a translation key or a plain string).
     *
     * @param  array<array-key, string>  $options
     */
    public function options(array $options): static
    {
        $this->kind = 'select';
        $this->options = $options;

        return $this;
    }

    /**
     * Narrows the query by the chosen value itself, where it is not an attribute's (Filament's name):
     * `->options([...])->query(fn (Builder $query, string $value) => …)`. Not on a table of array records.
     *
     * @param  Closure(Builder<*>, string): mixed  $callback
     */
    public function query(Closure $callback): static
    {
        $this->queryCallback = $callback;

        return $this;
    }

    /**
     * The records of the model's `belongsTo` relation, or of a `belongsToMany` one (the list then keeps the records
     * that hold the chosen one), each named by the related attribute, ordered by it unless `$modifyQueryUsing(Builder
     * $query)` orders them (it may narrow them too).
     *
     * @param  (Closure(Builder<Model>): mixed)|null  $modifyQueryUsing
     */
    public function relationship(string $name, string $titleAttribute = 'name', ?Closure $modifyQueryUsing = null): static
    {
        $this->kind = 'relation';
        $this->relation = $name;
        $this->titleAttribute = $titleAttribute;
        $this->modifyQuery = $modifyQueryUsing;

        return $this;
    }

    /**
     * Names each related record of `relationship()` by a closure instead of the title attribute (Filament's name):
     * `fn (Role $record) => $record->displayName()`. The related records are then read as models (one query still).
     *
     * @param  Closure(Model): string  $callback
     */
    public function getOptionLabelFromRecordUsing(Closure $callback): static
    {
        $this->optionLabelFromRecord = $callback;

        return $this;
    }
}
