<?php

namespace Hata\Blocks;

use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Support\Content\BlockType;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Content\Fields\Field;
use Hata\Support\Content\Fields\Gallery;
use Hata\Support\Content\Fields\Link;
use Hata\Support\Content\Fields\MediaFile;
use Hata\Support\Content\Fields\MenuItems;
use Hata\Support\Content\Fields\Repeater;
use Hata\Support\Content\Fields\RichText;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * A block's values as a view prints them, from what `Blocks` loaded for every block of the page (the files in one
 * query, the links' records in one query), so no view runs a query. By field kind:
 *
 * - `MediaFile`: the `Media` record, or null (no file, a file that is gone, or not an image for an image field);
 * - `Gallery`: a list of the `Media` images that still exist, in order;
 * - `Link`: `array{url: string, label: string, current: bool}`, or null when it leads nowhere (`MenuResolver`);
 * - `MenuItems`: the tree, each item `array{label, url, current, children}`, without items that lead nowhere;
 * - `Repeater`: the list of rows, each an array of its sub-fields resolved the same way;
 * - `RichText`: the cleaned HTML with its images' addresses, as an `HtmlString`;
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

        foreach ($type->fields() as $field) {
            if ($field->holdsMedia()) {
                $ids = [...$ids, ...$field->mediaIds($block->fieldValue($field->name))];
            }
        }

        return array_values(array_unique(array_map(intval(...), $ids)));
    }

    /**
     * The groups of the records a block's links lead to.
     *
     * @return list<int>
     */
    public static function linkGroups(Entry $block): array
    {
        $groups = [];

        foreach ($block->type()->fields() as $field) {
            if ($field->holdsLinks()) {
                $groups = [...$groups, ...$field->linkGroups($block->fieldValue($field->name))];
            }
        }

        return array_values(array_unique($groups));
    }

    /**
     * Every field of the block's type, by name, ready to print.
     *
     * @return array<string, mixed>
     */
    public function of(Entry $block): array
    {
        $fields = [];

        foreach ($block->type()->fields() as $field) {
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
            $field instanceof Repeater => $this->rows($field, $stored),
            $field instanceof MenuItems => $this->links->items($stored),
            $field instanceof Link => $this->links->link($stored),
            $field instanceof MediaFile => $this->file($field, $stored),
            $field instanceof Gallery => $this->images($field, $stored),
            $field instanceof RichText => $this->renderer->render(is_string($stored) ? $stored : null, $this->media),
            default => $stored,
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(Repeater $repeater, mixed $stored): array
    {
        $rows = [];

        foreach (is_array($stored) ? $stored : [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $values = [];

            foreach ($repeater->subFields as $field) {
                $values[$field->name] = $this->value($field, $row[$field->name] ?? null);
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
