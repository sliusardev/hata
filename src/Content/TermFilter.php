<?php

namespace Hata\Content;

use Hata\Models\Entry;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The filter by a taxonomy's terms on the lists of the types it classifies (`?filter[<taxonomy key>]=<term id>`),
 * registered on `content.@records` when the taxonomy registers (`ContentTypes::register()`), so a taxonomy registered
 * after its types still gets one. Shown on a list whose type the taxonomy classifies while the taxonomy is on and
 * wants a filter (`ContentType::hasListFilter()`); several of them narrow the list to records filed under all their
 * terms. Its options are the live terms of the language the list shows, else of every language of the site, each then
 * with its language's code on a site of several, in tree order (one query per list render, at most `OPTIONS` terms);
 * a value that is not one of them narrows nothing. Registering costs no query.
 */
final class TermFilter
{
    /**
     * How many terms the filter of one taxonomy offers.
     */
    public const int OPTIONS = 300;

    public static function for(ContentType $taxonomy): TableFilter
    {
        $key = $taxonomy->key();

        return new TableFilter(
            key: $key,
            label: "{$taxonomy->translationGroup('content')}.types.{$key}.plural",
            options: function (ListContext $context) use ($key): array {
                $codes = $context->locale !== null ? [$context->locale] : app(ContentLocales::class)->codes();
                $options = [];

                $terms = Entry::query()
                    ->ofType($key)
                    ->whereIn('locale', $codes)
                    ->orderBy('locale')
                    ->orderByRaw("replace(path, '/', ' ') asc")
                    ->limit(self::OPTIONS)
                    ->get(['id', 'locale', 'title', 'path']);

                foreach ($terms as $term) {
                    $options[(string) $term->id] = str_repeat("\u{00A0}\u{00A0}", min($term->depth(), 6)).$term->title.(count($codes) > 1 ? ' ('.mb_strtoupper($term->locale).')' : '');
                }

                return $options;
            },
            apply: fn (Builder $query, string $term) => $query->whereExists(fn (QueryBuilder $filed) => $filed
                ->selectRaw('1')
                ->from('entry_terms')
                ->whereColumn('entry_terms.entry_id', $query->qualifyColumn('id'))
                ->where('entry_terms.term_id', (int) $term)),
            visibleIn: function (ListContext $context) use ($taxonomy): bool {
                $types = app(ContentTypes::class);

                return $context->type !== null && $taxonomy->hasListFilter()
                    && in_array($context->type->key(), $taxonomy->taxonomyOf(), true)
                    && $types->isActive($taxonomy->key());
            },
            order: 20,
        );
    }
}
