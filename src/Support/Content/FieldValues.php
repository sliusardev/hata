<?php

namespace Hata\Support\Content;

use Hata\Blocks\BlockContext;
use Hata\Blocks\MenuLink;
use Hata\Blocks\MenuResolver;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\RowsField;
use Hata\Models\Media;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Support\Collection;

/**
 * A field's stored value as a public view prints it, from files and link targets loaded before in batches (the files
 * in `$media`, the links in `$links`), so no value runs a query. One resolver for a block type's fields
 * (`BlockFields`), a record's (`Entry::publicFields()`) and a `Builder`'s blocks (`BuilderBlocks`). By field kind:
 *
 * - `MediaFile`: the `Media` record, or null (no file, a file that is gone, or not an image for an image field);
 * - `Gallery`: a list of the `Media` images that still exist, in order;
 * - `Link`: `array{url: string, label: string, current: bool}`, or null when it leads nowhere (`MenuResolver`);
 * - `MenuItems`: the tree, each item `array{label, url, current, children}`, without items that lead nowhere;
 * - `Builder`: `list<array{type: string, data: array<string, mixed>}>`, its blocks of a declared kind whose `data` is
 *   a map, in order, `data` holding each of the kind's fields by name resolved the same way (a block of a kind
 *   removed from code, or an item that is no block, is left out);
 * - `Repeater`: the list of its rows, each an array of its sub-fields by name resolved the same way;
 * - `RichEditor`: the cleaned HTML with its images' addresses, as an `HtmlString`;
 * - any other field: the stored value as it is.
 */
final class FieldValues
{
    /**
     * @param  Collection<int, Media>  $media  the files the values use, by id
     */
    public function __construct(
        private readonly Collection $media,
        private readonly MenuResolver $links,
        private readonly BodyRenderer $renderer,
    ) {}

    /**
     * The resolver for the values of one page's record: its files (one query) and the targets of its links (one query,
     * and one per linked resource) loaded in the page's language; no query for what the values do not hold.
     *
     * @param  list<int>  $mediaIds
     * @param  list<MenuLink>  $links
     */
    public static function load(array $mediaIds, array $links, BodyRenderer $renderer): self
    {
        $locales = app(ContentLocales::class);
        $resolver = new MenuResolver($locales->current()->code, app(BlockContext::class), app(ContentTypes::class), $locales);

        if ($links !== []) {
            $resolver->load($links);
        }

        /** @var Collection<int, Media> $media */
        $media = $mediaIds === [] ? new Collection : Media::query()->whereKey($mediaIds)->get()->keyBy('id');

        return new self($media, $resolver, $renderer);
    }

    public function value(Field $field, mixed $stored): mixed
    {
        return match (true) {
            $field instanceof Builder => $this->blocks($field, $stored),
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
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private function blocks(Builder $builder, mixed $stored): array
    {
        $blocks = [];

        foreach ($builder->items($stored) as $item) {
            $fields = $builder->fieldsOf($item);

            if ($fields === null || ! is_array($item['data'] ?? null)) {
                continue;
            }

            $blocks[] = ['type' => (string) $item['type'], 'data' => $this->values($fields, $item['data'])];
        }

        return $blocks;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(RowsField $list, mixed $stored): array
    {
        $rows = [];

        foreach ($list->items($stored) as $item) {
            $fields = $list->fieldsOf($item);

            if ($fields !== null) {
                $rows[] = $this->values($fields, $list->dataOf($item));
            }
        }

        return $rows;
    }

    /**
     * @param  list<Field>  $fields
     * @param  array<array-key, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(array $fields, array $data): array
    {
        $values = [];

        foreach ($fields as $field) {
            $values[$field->name] = $this->value($field, $data[$field->name] ?? null);
        }

        return $values;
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
