<?php

namespace Hata\Blocks;

use Hata\Content\BlockType;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\RowsField;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Content\BodySanitizer;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * A block's values as a view prints them, from what `Blocks` loaded for every block of the page (the files in one
 * query, the links' records in one query and those of each linked resource in one), so no view runs a query. By field kind:
 *
 * - `MediaFile`: the `Media` record, or null (no file, a file that is gone, or not an image for an image field);
 * - `Gallery`: a list of the `Media` images that still exist, in order;
 * - `Link`: `array{url: string, label: string, current: bool}`, or null when it leads nowhere (`MenuResolver`);
 * - `MenuItems`: the tree, each item `array{label, url, current, children}`, without items that lead nowhere;
 * - `Repeater` (a list, `RowsField`): the list of its items of a known kind, each an array of its sub-fields resolved
 *   the same way;
 * - `RichEditor`: the cleaned HTML with its images' addresses, as an `HtmlString`;
 * - any other field: the stored value as it is (shared fields from the group).
 *
 * The block's type then has the last word (`BlockType::present()`): Contacts hands over checked contacts, Slider drops
 * the slides left empty.
 */
final class BlockFields
{
    /**
     * @param  Collection<int, Media>  $media  the files of the page's blocks, by id
     */
    public function __construct(
        private readonly Collection $media,
        private readonly MenuResolver $links,
        private readonly BodyRenderer $renderer,
    ) {}

    /**
     * The files a block's body and fields use.
     *
     * @return list<int>
     */
    public static function mediaIds(Entry $block): array
    {
        $type = $block->type();
        $ids = $type->supports('body') ? app(BodySanitizer::class)->mediaIds($block->body) : [];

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
            $fields[$field->name] = $this->value($field, $block->fieldValue($field->name));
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

    private function value(Field $field, mixed $stored): mixed
    {
        return match (true) {
            $field instanceof RowsField => $this->rows($field, $stored),
            $field instanceof MenuItems => $this->links->items($stored),
            $field instanceof Link => $this->links->link($stored),
            $field instanceof MediaFile => $this->file($field, $stored),
            $field instanceof Gallery => $this->images($field, $stored),
            $field instanceof RichEditor => $this->renderer->render(is_string($stored) ? $stored : null, $this->media),
            default => $stored,
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(RowsField $list, mixed $stored): array
    {
        $rows = [];

        foreach ($list->items($stored) as $item) {
            $fields = $list->fieldsOf($item);

            if ($fields === null) {
                continue;
            }

            $data = $list->dataOf($item);
            $values = [];

            foreach ($fields as $field) {
                $values[$field->name] = $this->value($field, $data[$field->name] ?? null);
            }

            $rows[] = $values;
        }

        return $rows;
    }

    private function file(MediaFile $field, mixed $stored): ?Media
    {
        $id = $field->mediaIds($stored)[0] ?? null;
        $file = $id === null ? null : $this->media->get($id);

        if (! $file instanceof Media || ($field->accept === 'image' && ! $file->isImage())) {
            return null;
        }

        return $file;
    }

    /**
     * @return list<Media>
     */
    private function images(Gallery $field, mixed $stored): array
    {
        $images = [];

        foreach ($field->mediaIds($stored) as $id) {
            $file = $this->media->get($id);

            if ($file instanceof Media && $file->isImage()) {
                $images[] = $file;
            }
        }

        return $images;
    }
}
