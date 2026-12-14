<?php

namespace Hata\Support\Content;

use Hata\Blocks\MenuLink;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Link;
use Hata\Models\Entry;
use Hata\Resources\Resource;
use Illuminate\Support\Facades\Gate;

/**
 * The titles a form shows for the records its links and a block's Placement card lead to, by `MenuLink::targetKey()`:
 * a content record by its group, the translation in the form's language, else another one (its language shown),
 * with its type's label and whether the type is a tree; a resource's record by `<resource>:<key>`, the record the
 * link names, with the resource's singular label. One query for every content group, and one per resource linked;
 * none without any. A group whose records are all gone or in the trash, or a resource record that is gone or in the
 * trash, is missing, and the link editor and the card say so.
 *
 * A record of a type the actor may not list (`viewAny`), or of a resource they may not view, is `withheld`: its title
 * is a neutral "a record you may not view" in the form's language, so walking ids reads no titles; the link or page
 * itself is kept, shown and saved back as it is.
 */
final class LinkTitles
{
    /**
     * @param  list<int>  $groups  content groups
     * @param  array<string, list<int|string>>  $records  resource key => record keys
     * @return array<int|string, array{title: string, locale: string, type: string, hierarchical: bool, withheld: bool}>
     */
    public static function for(array $groups, array $records, string $locale, ?HataUser $actor): array
    {
        // a union, not a spread: a spread would renumber the groups' integer keys
        return self::entries($groups, $locale, $actor) + self::records($records, $locale, $actor);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{title: string, locale: string, type: string, hierarchical: bool, withheld: bool}>
     */
    private static function entries(array $ids, string $locale, ?HataUser $actor): array
    {
        $types = app(ContentTypes::class)->routable();

        if ($ids === [] || $types === []) {
            return [];
        }

        $labels = [];
        $trees = [];
        $listed = [];

        foreach ($types as $type) {
            $labels[$type->key()] = $type->modelLabel();
            $trees[$type->key()] = $type->hierarchical();
            $listed[$type->key()] = $actor !== null && Gate::forUser($actor)->allows('viewAny', [Entry::class, $type->key()]);
        }

        $titles = [];

        $found = Entry::query()
            ->whereIn('entry_group_id', array_values(array_unique($ids)))
            ->whereIn('type', array_keys($labels))
            ->orderBy('id')
            ->get(['id', 'entry_group_id', 'type', 'locale', 'title']);

        foreach ($found as $record) {
            $known = $titles[$record->entry_group_id] ?? null;

            if (! $listed[$record->type]) {
                $titles[$record->entry_group_id] ??= ['title' => (string) __('hata::content.form.link.withheld'), 'locale' => $locale, 'type' => $labels[$record->type], 'hierarchical' => $trees[$record->type], 'withheld' => true];
            } elseif ($known === null || ($known['locale'] !== $locale && $record->locale === $locale)) {
                $titles[$record->entry_group_id] = ['title' => (string) $record->title, 'locale' => (string) $record->locale, 'type' => $labels[$record->type], 'hierarchical' => $trees[$record->type], 'withheld' => false];
            }
        }

        return $titles;
    }

    /**
     * @param  array<string, list<int|string>>  $records  resource key => record keys
     * @return array<string, array{title: string, locale: string, type: string, hierarchical: bool, withheld: bool}>
     */
    private static function records(array $records, string $locale, ?HataUser $actor): array
    {
        $titles = [];
        $resources = Link::linkableResources();

        foreach ($records as $key => $ids) {
            $resource = $resources[$key] ?? null;

            if (! $resource instanceof Resource) {
                continue;
            }

            $withheld = $actor === null || ! $resource->allows('view', $actor);
            $translatable = $resource->isTranslatable();

            foreach ($resource->recordQuery()->whereKey($ids)->get() as $record) {
                $titles[MenuLink::recordKey($key, $record->getKey())] = [
                    'title' => $withheld ? (string) __('hata::content.form.link.withheld') : $resource->getRecordTitle($record),
                    'locale' => $translatable && ! $withheld ? (string) $record->getAttribute('locale') : $locale,
                    'type' => $resource->modelLabel(),
                    'hierarchical' => false,
                    'withheld' => $withheld,
                ];
            }
        }

        return $titles;
    }
}
