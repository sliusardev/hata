<?php

namespace Hata\Support\Content;

/**
 * A kind of block: a content type whose records are never pages of their own but are drawn inside the pages, in the
 * positions a theme declares (a footer, a notice, contacts, a menu). It shares the content-type registry (one key
 * space, `<key>.view|create|edit|delete`, the switch in Site settings → Content types) and the `entries` table, but
 * is flat and has no public address: the router, the sitemap, the public lists and the content menu group leave it
 * out. Its slugs and paths are internal (unique per type and language, as for any type).
 */
abstract class BlockType extends ContentType
{
    /**
     * A block type has no list of its own: its records are on the Blocks page, narrowed to the type.
     */
    final public function adminListUrl(array $query = []): string
    {
        return route('admin.blocks', ['type' => $this->key(), ...$query]);
    }

    final public function routable(): bool
    {
        return false;
    }

    final public function hierarchical(): bool
    {
        return false;
    }

    final public function base(string $locale): ?string
    {
        return null;
    }

    /**
     * A block has no SEO part (no page, no head) and no image unless the type opts in by leaving `image` out of its
     * own list. A type that drops more parts adds them: `[...parent::without(), 'body']`.
     *
     * @return list<string>
     */
    protected function without(): array
    {
        return ['seo', 'image'];
    }

    /**
     * The last word on what the block's views get: the fields already resolved by kind (`Hata\Blocks\BlockFields`),
     * for a type to check, split or drop values once, so no view of any theme does it. Runs no query.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    public function present(array $fields): array
    {
        return $fields;
    }

    /**
     * Never `seo`, whatever `without()` says: a block is not a page.
     */
    public function supports(string $feature): bool
    {
        return $feature !== 'seo' && parent::supports($feature);
    }
}
