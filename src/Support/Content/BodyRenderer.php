<?php

namespace Hata\Support\Content;

use Dom\HTMLDocument;
use Hata\Models\Media;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Prepares a stored body for the page. The HTML was sanitized on save and is not sanitized again; only the image
 * and table nodes change: each image gets its file's current address, size and lazy loading, an image whose file is
 * gone (or is no longer an image) is dropped, and each table (not one nested in another) is wrapped in
 * `<div class="hata-table">`, which scrolls sideways when the table is wider than the page. A body with neither is
 * returned as it is, without parsing.
 */
class BodyRenderer
{
    /**
     * `$files` are the files already loaded, by id (a page that draws several bodies loads them all in one query);
     * without them the body's files are read in one query of their own, none for a body without images.
     *
     * @param  Collection<int, Media>|null  $files
     */
    public function render(?string $html, ?Collection $files = null): HtmlString
    {
        $hasImages = $html !== null && str_contains($html, '<img');
        $hasTables = $html !== null && str_contains($html, '<table');

        if (! $hasImages && ! $hasTables) {
            return new HtmlString((string) $html);
        }

        $document = BodySanitizer::load((string) $html);

        if ($hasImages) {
            $this->resolveImages($document, $files);
        }

        if ($hasTables) {
            $this->wrapTables($document);
        }

        return new HtmlString((string) BodySanitizer::html($document));
    }

    /**
     * @param  Collection<int, Media>|null  $files
     */
    private function resolveImages(HTMLDocument $document, ?Collection $files): void
    {
        $images = BodySanitizer::images($document);

        $ids = array_values(array_unique(array_filter(
            array_map(fn ($image): int => (int) $image->getAttribute('data-media-id'), $images),
        )));

        $files ??= $ids === [] ? collect() : Media::query()->whereIn('id', $ids)->get()->keyBy('id');

        foreach ($images as $image) {
            $file = $files->get((int) $image->getAttribute('data-media-id'));

            if (! $file instanceof Media || ! $file->isImage()) {
                $image->remove();

                continue;
            }

            $alt = trim($image->getAttribute('alt') ?? '');

            $image->removeAttribute('data-media-id');
            $image->setAttribute('src', $file->url());

            if ($file->width !== null && $file->height !== null) {
                $image->setAttribute('width', (string) $file->width);
                $image->setAttribute('height', (string) $file->height);
            }

            $image->setAttribute('alt', $alt !== '' ? $alt : $file->altFor(app()->getLocale()));
            $image->setAttribute('loading', 'lazy');
            $image->setAttribute('decoding', 'async');
        }
    }

    private function wrapTables(HTMLDocument $document): void
    {
        foreach ($document->body->querySelectorAll('table') as $table) {
            if ($table->parentElement?->closest('table') !== null) {
                continue;
            }

            $wrapper = $document->createElement('div');
            $wrapper->setAttribute('class', 'hata-table');
            $table->before($wrapper);
            $wrapper->append($table);
        }
    }
}
