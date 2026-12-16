<?php

namespace Hata\Content;

use Hata\Blocks\BlockPositions;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Auth;

/**
 * The two filters of All blocks (`BlocksResource`, registered on `content.@blocks` by `ContentServiceProvider`):
 * Type (`?filter[type]=<key>`, drawn while the user may view two or more block types; it narrows the rows, the tabs'
 * counts, the members the list holds and "Empty the trash", and Clear filters keeps it) and Position
 * (`?filter[position]=`, a position of the theme in use, `_none` or `_other`; it narrows the rows only, a subquery
 * with no query of its own: the tabs' counts and "Empty the trash" ignore it, as they ignore the search).
 */
final class BlockListFilters
{
    /**
     * The Position filter's value for blocks placed nowhere (a theme's position key never starts with `_`).
     */
    public const string POSITION_NONE = '_none';

    /**
     * The Position filter's value for blocks whose stored position the theme in use lacks.
     */
    public const string POSITION_OTHER = '_other';

    public static function type(): TableFilter
    {
        return new TableFilter(
            key: 'type',
            label: 'hata::blocks.list.columns.type',
            options: function (ListContext $context): array {
                $options = [];

                foreach (self::viewableTypes($context) as $type) {
                    $options[$type->key()] = $type->pluralModelLabel();
                }

                return $options;
            },
            apply: fn (Builder $query, string $value) => $query->where($query->qualifyColumn('type'), $value),
            visibleIn: fn (ListContext $context): bool => count(self::viewableTypes($context)) > 1,
            order: 10,
            placeholder: 'hata::blocks.list.type_all',
            persistsOnClear: true,
        );
    }

    public static function position(): TableFilter
    {
        return new TableFilter(
            key: 'position',
            label: 'hata::blocks.placement.position',
            // `+`, not a spread: a numeric key ('2024') is an int array key and a spread would renumber it
            options: fn (): array => app(BlockPositions::class)->labels() + [
                self::POSITION_NONE => __('hata::blocks.list.position_none'),
                self::POSITION_OTHER => __('hata::blocks.list.position_other'),
            ],
            apply: function (Builder $query, string $value): void {
                $placed = fn (QueryBuilder $placement): QueryBuilder => $placement
                    ->selectRaw('1')
                    ->from('block_placements')
                    ->whereColumn('block_placements.entry_group_id', $query->qualifyColumn('entry_group_id'))
                    ->whereNotNull('block_placements.position');

                match ($value) {
                    self::POSITION_NONE => $query->whereNotExists($placed),
                    self::POSITION_OTHER => $query->whereExists(fn (QueryBuilder $placement) => $placed($placement)
                        ->whereNotIn('block_placements.position', array_map(strval(...), array_keys(app(BlockPositions::class)->labels())))),
                    default => $query->whereExists(fn (QueryBuilder $placement) => $placed($placement)->where('block_placements.position', $value)),
                };
            },
            order: 20,
            placeholder: 'hata::blocks.list.position_all',
            rowsOnly: true,
        );
    }

    /**
     * The block types the list's user may view (the group's members that allow `view`), asked once per request.
     *
     * @return list<\Hata\Resources\Resource>
     */
    private static function viewableTypes(ListContext $context): array
    {
        $user = Auth::user();

        return $context->resource instanceof BlocksResource && $user instanceof HataUser ? $context->resource->allowedMembers('view', $user) : [];
    }
}
