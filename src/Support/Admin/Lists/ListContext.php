<?php

namespace Hata\Support\Admin\Lists;

use Hata\Content\ContentType;
use Hata\Resources\Resource;

/**
 * What a list extension is told about the list it is drawn for: its target (`resources.users`, `content.posts`,
 * `content.@blocks`, `resources.machines`), the content type (null for users, a resource, and a list of several
 * types: the Blocks list), the content types whose records the list holds in its current view (one for a content
 * type's list, the block types the Blocks list shows, none for users and a resource), the open tab's key (`all`,
 * `trash`, a site's `vip`, …) and whether that tab is a trash (`$trash`, `Tab::trash()`, whatever its key), the
 * resource of a resource's list (null elsewhere) and the one language the list shows (`$locale`, a code of the site;
 * null for every language, or a list without languages).
 */
final readonly class ListContext
{
    /**
     * @var list<ContentType>
     */
    public array $types;

    public bool $trash;

    /**
     * @param  list<ContentType>  $types  Left empty, the list holds `$type` alone (or nothing typed).
     * @param  bool|null  $trash  Left null, the tab keyed `trash` is the trash.
     */
    public function __construct(
        public string $target,
        public ?ContentType $type,
        public string $tab = 'all',
        array $types = [],
        public ?Resource $resource = null,
        public ?string $locale = null,
        ?bool $trash = null,
    ) {
        $this->types = $types === [] && $type !== null ? [$type] : $types;
        $this->trash = $trash ?? $tab === 'trash';
    }

    /**
     * Whether the open tab is a trash (`Tab::trash()`).
     */
    public function isTrash(): bool
    {
        return $this->trash;
    }

    public function isTaxonomy(): bool
    {
        return $this->type?->isTaxonomy() ?? false;
    }

    /**
     * Whether at least one of the listed types has the form part (`publication`, `author`, `image`, …): a column of
     * that part has something to show.
     */
    public function supports(string $part): bool
    {
        return array_any($this->types, fn (ContentType $type): bool => $type->supports($part));
    }
}
