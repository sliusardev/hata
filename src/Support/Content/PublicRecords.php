<?php

namespace Hata\Support\Content;

use Hata\Models\Entry;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Collection;

/**
 * The public records a page shows beside its own: a list of a type's records, a record's subpages and its parent.
 * What every theme would otherwise query for itself (the latest posts on the home page, a catalog category's items,
 * the page of a template), behind the helpers `records()` and the model's `Entry::subpages()` and `parentPage()`.
 * Only public records (`PublicEntries`: those whose pages open) in one language, their image loaded; every answer is remembered for the request, so a view
 * may ask twice (`isNotEmpty()`, then the loop) for one query. Scoped: one instance per request.
 */
final class PublicRecords
{
    /**
     * The most records one list holds, so a call without a limit never loads a whole table.
     */
    public const int MAX = 200;

    /** @var array<string, Collection<int, Entry>> */
    private array $lists = [];

    /** @var array<int, Collection<int, Entry>> */
    private array $children = [];

    /** @var array<int, Entry|null> */
    private array $parents = [];

    public function __construct(private readonly ContentTypes $types, private readonly ContentLocales $locales) {}

    /**
     * The public records of a type in the page's language; empty for a type that is not registered or is switched
     * off. `template` keeps the records an editor gave that template, `top` those without a parent. Newest first for a
     * flat type and by address for a hierarchical one, unless `newest` says otherwise. One query.
     *
     * @return Collection<int, Entry>
     */
    public function list(string $type, ?int $limit = null, ?string $template = null, bool $top = false, ?bool $newest = null): Collection
    {
        if (! $this->types->isActive($type)) {
            return new Collection;
        }

        $locale = $this->locales->current()->code;
        $limit = max(1, min($limit ?? self::MAX, self::MAX));
        $newest ??= ! $this->types->get($type)->hierarchical();
        $key = implode('|', [$type, $locale, $limit, $template ?? '', (int) $top, (int) $newest]);

        return $this->lists[$key] ??= PublicEntries::ofTypes(Entry::query(), [$this->types->get($type)])
            ->inLocale($locale)
            ->when($template !== null, fn ($query) => $query->where('template', $template))
            ->when($top, fn ($query) => $query->whereNull('parent_id'))
            ->when($newest, fn ($query) => $query->orderByDesc('published_at')->orderByDesc('id'), fn ($query) => $query->orderBy('path'))
            ->limit($limit)
            ->with('image')
            ->get();
    }

    /**
     * The public records directly under a record, in its language, by address; empty for a flat type. One query.
     *
     * @return Collection<int, Entry>
     */
    public function childrenOf(Entry $entry): Collection
    {
        if (! $this->types->isActive($entry->type) || ! $entry->type()->hierarchical()) {
            return new Collection;
        }

        return $this->children[$entry->id] ??= PublicEntries::ofTypes(Entry::query(), [$entry->type()])
            ->inLocale($entry->locale)
            ->where('parent_id', $entry->id)
            ->orderBy('path')
            ->limit(self::MAX)
            ->with('image')
            ->get();
    }

    /**
     * The record a record sits under, when it is public; null at the top. One query by primary key.
     */
    public function parentOf(Entry $entry): ?Entry
    {
        if ($entry->parent_id === null) {
            return null;
        }

        if (! array_key_exists($entry->id, $this->parents)) {
            $this->parents[$entry->id] = PublicEntries::ofTypes(Entry::query(), [$entry->type()])->find($entry->parent_id);
        }

        return $this->parents[$entry->id];
    }
}
