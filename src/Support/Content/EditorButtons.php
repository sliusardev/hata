<?php

namespace Hata\Support\Content;

use InvalidArgumentException;

/**
 * The rich text editor's buttons (Filament's names where the meaning is the same), where the toolbar draws them, and
 * the markup each one lets a field store.
 */
final class EditorButtons
{
    /**
     * Every button, in the order a field's buttons are listed.
     *
     * @var list<string>
     */
    public const ALL = [
        'bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'code', 'link', 'h2', 'h3', 'h4',
        'alignStart', 'alignCenter', 'alignEnd', 'alignJustify', 'bulletList', 'orderedList', 'blockquote', 'codeBlock',
        'horizontalRule', 'table', 'attachFiles', 'details', 'clearFormatting', 'undo', 'redo', 'video', 'source',
        'fullscreen',
    ];

    /**
     * The toolbar's fixed layout, left to right: the block select, marks, lists, the alignment menu, links and media,
     * the insert menu, clearing; then, on the right, the editor's own tools. Every button is in exactly one group.
     *
     * @var array<string, list<string>>
     */
    public const GROUPS = [
        'block' => ['h2', 'h3', 'h4'],
        'marks' => ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'code'],
        'lists' => ['bulletList', 'orderedList', 'blockquote'],
        'align' => ['alignStart', 'alignCenter', 'alignEnd', 'alignJustify'],
        'media' => ['link', 'attachFiles', 'video'],
        'insert' => ['table', 'horizontalRule', 'codeBlock', 'details'],
        'clear' => ['clearFormatting'],
        'tools' => ['source', 'fullscreen', 'undo', 'redo'],
    ];

    /**
     * The alignment each alignment button stores as `text-align`.
     *
     * @var array<string, string>
     */
    public const ALIGNMENTS = ['alignStart' => 'start', 'alignCenter' => 'center', 'alignEnd' => 'end', 'alignJustify' => 'justify'];

    /**
     * The elements every field may store, whatever its buttons.
     */
    private const BASE = ['p' => [], 'br' => []];

    /**
     * The elements, with their attributes, each button lets a field store. An element several buttons give keeps the
     * attributes of all of them.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const MARKUP = [
        'bold' => ['strong' => []],
        'italic' => ['em' => []],
        'underline' => ['u' => []],
        'strike' => ['s' => []],
        'subscript' => ['sub' => []],
        'superscript' => ['sup' => []],
        'code' => ['code' => []],
        'link' => ['a' => ['href', 'target']],
        'h2' => ['h2' => []],
        'h3' => ['h3' => []],
        'h4' => ['h4' => []],
        'bulletList' => ['ul' => [], 'li' => []],
        'orderedList' => ['ol' => [], 'li' => []],
        'blockquote' => ['blockquote' => []],
        'codeBlock' => ['pre' => [], 'code' => []],
        'horizontalRule' => ['hr' => []],
        'table' => ['table' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan']],
        'attachFiles' => ['img' => ['data-media-id', 'alt'], 'figure' => ['data-align', 'data-width', 'data-wrap'], 'figcaption' => []],
        'details' => ['details' => ['open'], 'summary' => [], 'div' => ['data-type']],
        'video' => ['figure' => ['data-embed', 'data-id', 'data-hash'], 'figcaption' => []],
    ];

    /**
     * The buttons, checked and in the order of ALL, each once. Filament 4's groups (a list of lists of names,
     * `[['bold', 'italic'], ['h2', 'h3']]`) are read as one list: the toolbar's layout is fixed anyway.
     *
     * @param  array<mixed>  $buttons
     * @return list<string>
     *
     * @throws InvalidArgumentException for a name that is not a button
     */
    public static function validate(array $buttons): array
    {
        $buttons = array_merge(...array_map(fn (mixed $button): array => is_array($button) ? array_values($button) : [$button], array_values($buttons)));
        $unknown = array_filter($buttons, fn (mixed $button): bool => ! in_array($button, self::ALL, true));

        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(
                'Unknown rich editor button [%s]. The buttons are: %s.',
                implode(', ', array_map(fn (mixed $button): string => is_scalar($button) ? (string) $button : get_debug_type($button), $unknown)),
                implode(', ', self::ALL),
            ));
        }

        return array_values(array_intersect(self::ALL, $buttons));
    }

    /**
     * The elements a field with these buttons may store, each with its allowed attributes.
     *
     * @param  list<string>  $buttons
     * @return array<string, list<string>>
     */
    public static function tagsFor(array $buttons): array
    {
        $tags = self::BASE;

        foreach ($buttons as $button) {
            foreach (self::MARKUP[$button] ?? [] as $element => $attributes) {
                $tags[$element] = array_values(array_unique([...$tags[$element] ?? [], ...$attributes]));
            }
        }

        $alignments = self::alignmentsFor($buttons);

        if ($alignments !== []) {
            foreach (['p', 'h2', 'h3', 'h4'] as $element) {
                if (isset($tags[$element])) {
                    $tags[$element][] = 'style';
                }
            }
        }

        return $tags;
    }

    /**
     * The `text-align` values a field with these buttons may store.
     *
     * @param  list<string>  $buttons
     * @return list<string>
     */
    public static function alignmentsFor(array $buttons): array
    {
        return array_values(array_intersect_key(self::ALIGNMENTS, array_flip($buttons)));
    }
}
