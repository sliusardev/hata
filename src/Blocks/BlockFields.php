<?php

namespace Hata\Blocks;

use Hata\Content\BlockType;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Content\FieldValues;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * A block's values as a view prints them, from what `Blocks` loaded for every block of the page (the files in one
 * query, the links' records in one query and those of each linked resource in one), so no view runs a query. Each
 * field's value is resolved by `FieldValues` (a file is its `Media`, a link `{url, label, current}`, rich text an
 * `HtmlString`, a `Builder` the list of its blocks `{type, data}`, a `Repeater` its rows, …).
 *
 * The block's type then has the last word (`BlockType::present()`): Contacts hands over checked contacts, Slider drops
 * the slides left empty.
 */
final class BlockFields
{
    private readonly FieldValues $values;

    /**
     * @param  Collection<int, Media>  $media  the files of the page's blocks, by id
     */
    public function __construct(
        private readonly Collection $media,
        MenuResolver $links,
        private readonly BodyRenderer $renderer,
    ) {
        $this->values = new FieldValues($media, $links, $renderer);
    }

    /**
     * The files a block's body (unless `$body` is false) and fields use.
     *
     * @return list<int>
     */
    public static function mediaIds(Entry $block, bool $body = true): array
    {
        $type = $block->type();
        $ids = $body && $type->supports('body') ? app(BodySanitizer::class)->mediaIds($block->body) : [];

        foreach ($type->valueFields() as $field) {
            if ($field->holdsMedia()) {
                $ids = [...$ids, ...$field->mediaIds($block->fieldValue($field->name))];
            }
        }

        return array_values(array_unique(array_map(intval(...), $ids)));
    }

    /**
     * The links a block's fields hold.
     *
     * @return list<MenuLink>
     */
    public static function links(Entry $block): array
    {
        $links = [];

        foreach ($block->type()->valueFields() as $field) {
            if ($field->holdsLinks()) {
                $links = [...$links, ...$field->links($block->fieldValue($field->name))];
            }
        }

        return $links;
    }

    /**
     * Every field of the block's type, by name, ready to print.
     *
     * @return array<string, mixed>
     */
    public function of(Entry $block): array
    {
        $fields = [];

        foreach ($block->type()->valueFields() as $field) {
            $fields[$field->name] = $this->values->value($field, $block->fieldValue($field->name));
        }

        $type = $block->type();

        return $type instanceof BlockType ? $type->present($fields) : $fields;
    }

    /**
     * The block's body with its images' addresses; empty for a type without a body.
     */
    public function body(Entry $block): HtmlString
    {
        return $this->renderer->render($block->type()->supports('body') ? $block->body : null, $this->media);
    }
}
