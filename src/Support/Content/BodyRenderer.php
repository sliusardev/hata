<?php

namespace Hata\Support\Content;

use Dom\HTMLDocument;
use Hata\Models\Media;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Prepares a stored body for the page. The HTML was sanitized on save and is not sanitized again; only the image,
 * video and table nodes change: each image gets its file's current address, size and lazy loading, an image whose file
 * is gone (or is no longer an image) is dropped with its figure, each video embed (`figure[data-embed]`) gets its
 * player (YouTube from youtube-nocookie.com, Vimeo with `dnt=1`) in a 16:9 frame, and each table (not one nested in
 * another) is wrapped in `<div class="hata-table">`, which scrolls sideways when the table is wider than the page. An
 * image figure keeps its `data-align` and `data-width`. A body with none of them is returned as it is, without parsing.
 */
class BodyRenderer
{
    /** The video frame's inline minimum: 16:9 unless a stylesheet sets --hata-embed-ratio. */
    public const string FRAME_STYLE = 'position:relative;aspect-ratio:var(--hata-embed-ratio,16/9)';

    /** The player fills the frame. */
    public const string PLAYER_STYLE = 'position:absolute;inset:0;width:100%;height:100%;border:0';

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
        $hasEmbeds = $html !== null && str_contains($html, 'data-embed');

        if (! $hasImages && ! $hasTables && ! $hasEmbeds) {
            return new HtmlString((string) $html);
        }

        $document = BodySanitizer::load((string) $html);

        if ($hasImages) {
            $this->resolveImages($document, $files);
        }

        if ($hasEmbeds) {
            $this->drawEmbeds($document);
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
                // A figure is the image's: its caption goes with it.
                $figure = $image->parentElement;
                ($figure?->localName === 'figure' && ! $figure->hasAttribute('data-embed') ? $figure : $image)->remove();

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

    /**
     * `<figure data-embed data-id data-hash?>` becomes `<figure class="hata-embed" data-embed>` holding
     * `div.hata-embed-frame > iframe` before its caption. The iframe's title is the caption's text, else "Video".
     * The frame and the player carry a minimal inline layout (16:9, the player filling the frame), so a video keeps
     * its shape in a theme that has not copied the rich text rules; the ratio is read from --hata-embed-ratio, so a
     * stylesheet can change it without !important. Render-time output: the sanitizer never sees it.
     */
    private function drawEmbeds(HTMLDocument $document): void
    {
        foreach (iterator_to_array($document->body->querySelectorAll('figure[data-embed]'), false) as $figure) {
            $embed = (string) $figure->getAttribute('data-embed');
            $src = VideoLink::playerUrl($embed, (string) $figure->getAttribute('data-id'), $figure->getAttribute('data-hash'));

            if ($src === null) {
                $figure->remove();

                continue;
            }

            $caption = $figure->querySelector('figcaption');
            $title = trim((string) $caption?->textContent);

            foreach (['data-embed', 'data-id', 'data-hash'] as $attribute) {
                $figure->removeAttribute($attribute);
            }

            $figure->setAttribute('class', 'hata-embed');
            $figure->setAttribute('data-embed', $embed);

            $iframe = $document->createElement('iframe');
            $iframe->setAttribute('src', $src);
            $iframe->setAttribute('title', $title !== '' ? $title : __('hata::content.public.video'));
            $iframe->setAttribute('loading', 'lazy');
            $iframe->setAttribute('allowfullscreen', '');
            $iframe->setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
            $iframe->setAttribute('allow', 'autoplay; encrypted-media; picture-in-picture; fullscreen');
            $iframe->setAttribute('style', self::PLAYER_STYLE);

            $frame = $document->createElement('div');
            $frame->setAttribute('class', 'hata-embed-frame');
            $frame->setAttribute('style', self::FRAME_STYLE);
            $frame->append($iframe);
            $figure->prepend($frame);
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
