<?php

namespace Hata\Widgets;

use Closure;

/**
 * The last place a screen's header and footer widgets are drawn (`HasPageWidgets`): when its view went through
 * neither the shared page header nor the central area (a site's page with a bare view of its own), the grids not yet
 * drawn go into its root element, the header's first and the footer's last, after the view is rendered and while
 * the screen is still the component being rendered, so each widget mounts as its child. A screen whose view drew
 * them, or that has none, is left as it is; any other component is not looked at.
 */
final class PageWidgetsFallback
{
    /**
     * Livewire's `render` listener: for a screen with widgets, what finishes its HTML.
     *
     * @return (Closure(string): string)|null
     */
    public static function listen(mixed $component): ?Closure
    {
        if (! $component instanceof HasPageWidgets) {
            return null;
        }

        return function (string $html) use ($component): string {
            $header = $component->drawHeaderWidgets();
            $footer = $component->drawFooterWidgets();

            return $header === null && $footer === null ? $html : self::insert($html, $header?->toHtml(), $footer?->toHtml());
        };
    }

    /**
     * The HTML with the header widgets right after its root element's opening tag and the footer widgets right
     * before its closing tag; as it is when it has no root element to put them in.
     */
    public static function insert(string $html, ?string $header, ?string $footer): string
    {
        // the root's opening tag, its attribute values quoted or not (a `>` inside quotes does not end it)
        if (preg_match('/\A(?:\s*<!--.*?-->)*\s*<([a-zA-Z][a-zA-Z0-9-]*)(?:\s+[^\s"\'>\/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?)*\s*>/s', $html, $open) !== 1) {
            return $html;
        }

        $start = strlen($open[0]);
        $end = self::closingTag($html, $open[1], $start);

        if ($end === null) {
            return $html;
        }

        $inner = substr($html, $start, $end - $start);

        if ($header !== null) {
            $inner = '<div class="hata-widget-area mb-6" data-test="header-widgets">'.$header.'</div>'.$inner;
        }

        if ($footer !== null) {
            $inner .= '<div class="hata-widget-area mt-6" data-test="footer-widgets">'.$footer.'</div>';
        }

        return substr($html, 0, $start).$inner.substr($html, $end);
    }

    /**
     * The offset of the root element's own closing tag: elements of its name are counted open and closed from the root
     * on, so markup after it (a second root, a trailing comment) stays outside; a tag of its name inside a comment, a
     * script or a style is not counted. Null when it is never closed.
     */
    private static function closingTag(string $html, string $name, int $from): ?int
    {
        // comments and script or style bodies are blanked (same length, so offsets hold): a tag inside them is text
        // a PCRE failure (a huge page) keeps the HTML as it is: the tags are counted as they are, never dropped
        $html = preg_replace_callback(
            '~<!--.*?-->|(<(script|style)\b[^>]*>).*?(?=</\2\s*>)~is',
            fn (array $m): string => ($m[1] ?? '').str_repeat(' ', strlen($m[0]) - strlen($m[1] ?? '')),
            $html,
        ) ?? $html;
        preg_match_all('/<(\/?)'.preg_quote($name, '/').'(?=[\s>\/])[^>]*?(\/?)>/i', $html, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER, $from);
        $depth = 1;

        foreach ($tags as $tag) {
            if ($tag[1][0] === '/') {
                $depth--;
            } elseif ($tag[2][0] !== '/') {
                $depth++;
            }

            if ($depth === 0) {
                return $tag[0][1];
            }
        }

        return null;
    }
}
