<?php

namespace Hata\Support\Content;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Text;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Makes the HTML of a record's body safe to store and print unescaped, and reads or edits its image nodes.
 *
 * Images are stored as <img data-media-id="…" alt="…">; their address is filled in by BodyRenderer.
 */
class BodySanitizer
{
    /** The longest body accepted, in bytes. The sanitizer's own default (20 000) would cut a long body silently. */
    public const MAX_LENGTH = 4_000_000;

    /** Marks the newline an HTML parser drops after <pre>, so it survives the sanitizer. */
    private const PRE_NEWLINE_MARK = "\u{E000}";

    /**
     * The sanitizers built so far, one per set of buttons (a request meets a few sets at most).
     *
     * @var array<string, HtmlSanitizer>
     */
    private array $sanitizers = [];

    /**
     * Sanitizes editor HTML with an allowlist; null when nothing is left.
     *
     * The allowlist is the markup of the field's buttons (EditorButtons::tagsFor()); null means every button. The
     * caller derives the buttons from the field's definition on the server, never from the request.
     *
     * @param  list<string>|null  $buttons
     */
    public function clean(?string $html, ?array $buttons = null): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $buttons = $buttons === null ? EditorButtons::ALL : EditorButtons::validate($buttons);
        $tags = EditorButtons::tagsFor($buttons);

        $clean = $this->sanitizer($buttons, $tags)->sanitize($this->prepare($html, $tags));

        $document = self::load($clean);

        foreach (self::images($document) as $image) {
            if (! $image->hasAttribute('data-media-id')) {
                $image->remove();
            }
        }

        $this->settleFigures($document);
        $this->settleDetails($document);

        foreach ($document->body->querySelectorAll('pre') as $pre) {
            $first = $pre->firstChild;

            if ($first instanceof Text && str_starts_with($first->data, self::PRE_NEWLINE_MARK)) {
                $first->data = substr($first->data, strlen(self::PRE_NEWLINE_MARK));
            }
        }

        foreach ($document->body->querySelectorAll('a') as $link) {
            if ($link->getAttribute('target') !== '_blank') {
                $link->removeAttribute('target');
                $link->removeAttribute('rel');
            } else {
                $link->setAttribute('rel', 'noopener noreferrer');
            }
        }

        if ($document->body->querySelector('img, hr, figure[data-embed]') === null
            && preg_match('/[^\s\p{Z}]/u', $document->body->textContent) !== 1) {
            return null;
        }

        return self::html($document);
    }

    /**
     * Ids of the image nodes, in order, each once.
     *
     * @return list<int>
     */
    public function mediaIds(?string $html): array
    {
        if ($html === null || ! str_contains($html, '<img')) {
            return [];
        }

        $ids = [];

        foreach (self::images(self::load($html)) as $image) {
            $id = (int) $image->getAttribute('data-media-id');

            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * The body without the images of one file, each with its figure (and caption); null when nothing is left.
     */
    public function withoutMedia(?string $html, int $mediaId): ?string
    {
        if ($html === null || ! str_contains($html, '<img')) {
            return $html;
        }

        $document = self::load($html);

        foreach (self::images($document) as $image) {
            if ((int) $image->getAttribute('data-media-id') === $mediaId) {
                $figure = $image->parentElement;
                ($figure?->localName === 'figure' ? $figure : $image)->remove();
            }
        }

        return self::html($document);
    }

    /**
     * Parses a body fragment as UTF-8 HTML.
     */
    public static function load(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString('<body>'.$html.'</body>', LIBXML_NOERROR, 'UTF-8');
    }

    /**
     * Serializes the fragment parsed by load(); null when it is empty. A <pre> whose text starts with a newline gets
     * one more, because the parser drops the first newline after <pre> and a second pass must not lose a line.
     */
    public static function html(HTMLDocument $document): ?string
    {
        foreach ($document->body->querySelectorAll('pre') as $pre) {
            $first = $pre->firstChild;

            if ($first instanceof Text && str_starts_with($first->data, "\n")) {
                $first->data = "\n".$first->data;
            }
        }

        $html = '';

        foreach ($document->body->childNodes as $node) {
            $html .= $document->saveHtml($node);
        }

        return trim($html) === '' ? null : $html;
    }

    /**
     * The image nodes, as a list safe to change while looping.
     *
     * @return list<Element>
     */
    public static function images(HTMLDocument $document): array
    {
        return iterator_to_array($document->body->querySelectorAll('img'), false);
    }

    /**
     * Cuts the input to the limit, then removes the head elements and marks the newline after <pre>.
     *
     * The sanitizer treats <style> and <title> (head elements) as unknown inside a body and, with unknown elements
     * blocked to keep their text, would leave their contents as text, so they go with their contents first.
     *
     * @param  array<string, list<string>>  $tags  the elements the field may store
     */
    private function prepare(string $html, array $tags): string
    {
        $html = str_replace(self::PRE_NEWLINE_MARK, '', mb_strcut($html, 0, self::MAX_LENGTH, 'UTF-8'));

        $document = self::load($html);

        foreach (iterator_to_array($document->body->querySelectorAll('style, title, head, link, meta, base'), false) as $element) {
            $element->remove();
        }

        // An embed is checked as a whole before the sanitizer checks its attributes one by one: a Vimeo hash it drops
        // would otherwise leave a valid-looking embed of another video.
        foreach (iterator_to_array($document->body->querySelectorAll('figure[data-embed]'), false) as $figure) {
            if (! self::isValidEmbed($figure)) {
                $figure->remove();
            }
        }

        // A heading the field does not offer (h1, h5, h6 from a paste, or a level switched off) and a caption or a
        // summary the field cannot hold stay paragraphs, so their text keeps a line of its own.
        foreach (iterator_to_array($document->body->querySelectorAll('h1, h2, h3, h4, h5, h6, figcaption, summary'), false) as $element) {
            if (! isset($tags[strtolower($element->localName)])) {
                self::rename($element, 'p');
            }
        }

        // Only a <pre> the field keeps gets the mark: elsewhere the sanitizer keeps its text, and the mark with it.
        if (isset($tags['pre'])) {
            foreach ($document->body->querySelectorAll('pre') as $pre) {
                $first = $pre->firstChild;

                if ($first instanceof Text && str_starts_with($first->data, "\n")) {
                    $first->data = self::PRE_NEWLINE_MARK.$first->data;
                }
            }
        }

        return $document->body->innerHTML;
    }

    /**
     * Gives every figure one of the two shapes the editor writes, else takes it apart: a video embed whose id fits its
     * provider holds at most a caption; an image figure holds its image and a caption, anything else in it moves out
     * after it. A figure with neither keeps its contents in its place, a caption as a paragraph; so does a caption
     * outside a figure.
     */
    private function settleFigures(HTMLDocument $document): void
    {
        foreach (iterator_to_array($document->body->querySelectorAll('figure'), false) as $figure) {
            if ($figure->hasAttribute('data-embed')) {
                if (! self::isValidEmbed($figure)) {
                    $figure->remove();

                    continue;
                }

                // A video is placed and sized by its frame alone: an image's placement would collapse it.
                $figure->removeAttribute('data-align');
                $figure->removeAttribute('data-width');
                $figure->removeAttribute('data-wrap');

                $caption = null;

                foreach (iterator_to_array($figure->childNodes, false) as $child) {
                    if ($caption === null && $child instanceof Element && $child->localName === 'figcaption') {
                        $caption = $child;
                    } else {
                        $figure->removeChild($child);
                    }
                }

                continue;
            }

            $figure->removeAttribute('data-id');
            $figure->removeAttribute('data-hash');

            // Text flows only beside a start or end figure; the editor writes no data-wrap otherwise.
            if (! in_array($figure->getAttribute('data-align'), ['start', 'end'], true)) {
                $figure->removeAttribute('data-wrap');
            }

            $image = null;
            $caption = null;

            foreach (self::elements($figure) as $child) {
                if ($image === null && $child->localName === 'img') {
                    $image = $child;
                } elseif ($caption === null && $child->localName === 'figcaption') {
                    $caption = $child;
                }
            }

            if ($image === null) {
                self::unwrap($figure);

                continue;
            }

            $moved = [];

            foreach (iterator_to_array($figure->childNodes, false) as $child) {
                if ($child === $image || $child === $caption) {
                    continue;
                }

                $figure->removeChild($child);

                if (! $child instanceof Text || trim($child->data) !== '') {
                    $moved[] = $child;
                }
            }

            $figure->after(...$moved);
        }

        foreach (iterator_to_array($document->body->querySelectorAll('figcaption'), false) as $caption) {
            if ($caption->parentElement?->localName !== 'figure') {
                self::rename($caption, 'p');
            }
        }
    }

    /**
     * Keeps a collapsible section's parts only inside one: a summary elsewhere becomes a paragraph, and a div that is
     * not a section's content (no `data-type`, or outside a section) leaves only its contents.
     */
    private function settleDetails(HTMLDocument $document): void
    {
        foreach (iterator_to_array($document->body->querySelectorAll('summary'), false) as $summary) {
            if ($summary->parentElement?->localName !== 'details') {
                self::rename($summary, 'p');
            }
        }

        foreach (iterator_to_array($document->body->querySelectorAll('div'), false) as $div) {
            if (! $div->hasAttribute('data-type') || $div->parentElement?->localName !== 'details') {
                self::unwrap($div);
            }
        }
    }

    /**
     * Puts the element's contents in its place, a caption among them as a paragraph.
     */
    private static function unwrap(Element $element): void
    {
        foreach (self::elements($element) as $child) {
            if ($child->localName === 'figcaption') {
                self::rename($child, 'p');
            }
        }

        $element->replaceWith(...iterator_to_array($element->childNodes, false));
    }

    /**
     * The element's child elements, as a list safe to change while looping.
     *
     * @return list<Element>
     */
    private static function elements(Element $element): array
    {
        return array_values(array_filter(iterator_to_array($element->childNodes, false), fn ($node): bool => $node instanceof Element));
    }

    /**
     * Whether a figure is a video embed whose id (and hash) fit its provider.
     */
    private static function isValidEmbed(Element $figure): bool
    {
        $id = $figure->getAttribute('data-id');

        return $id !== null && EmbedAttributeSanitizer::fits((string) $figure->getAttribute('data-embed'), $id, $figure->getAttribute('data-hash'));
    }

    /**
     * Replaces the element with one of another name holding its attributes and contents.
     */
    private static function rename(Element $element, string $name): void
    {
        $renamed = $element->ownerDocument->createElement($name);

        foreach (iterator_to_array($element->attributes, false) as $attribute) {
            $renamed->setAttribute($attribute->name, $attribute->value);
        }

        $renamed->append(...iterator_to_array($element->childNodes, false));
        $element->replaceWith($renamed);
    }

    /**
     * The sanitizer for one set of buttons, built once per set.
     *
     * @param  list<string>  $buttons
     * @param  array<string, list<string>>  $tags  the elements those buttons store, with their attributes
     */
    private function sanitizer(array $buttons, array $tags): HtmlSanitizer
    {
        $key = implode(',', $buttons);

        if (isset($this->sanitizers[$key])) {
            return $this->sanitizers[$key];
        }

        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Block)
            // No second cut: prepare() already bounds the input to MAX_LENGTH, and its serialization may grow past it
            // (each `&` comes back as `&amp;`), which the package would cut silently.
            ->withMaxInputLength(-1)
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->withAttributeSanitizer(new MediaIdAttributeSanitizer)
            ->withAttributeSanitizer(new TextAlignAttributeSanitizer(EditorButtons::alignmentsFor($buttons)))
            ->withAttributeSanitizer(new EmbedAttributeSanitizer)
            ->withAttributeSanitizer(new FixedValueAttributeSanitizer);

        foreach ($tags as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        foreach (['script', 'xmp', 'noembed', 'noframes', 'plaintext', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'template', 'noscript', 'textarea', 'select'] as $element) {
            $config = $config->dropElement($element);
        }

        return $this->sanitizers[$key] = new HtmlSanitizer($config);
    }
}
