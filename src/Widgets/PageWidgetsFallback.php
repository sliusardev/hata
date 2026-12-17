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
        if (preg_match('/\A(?:\s*<!--.*?-->)*\s*<[a-zA-Z][a-zA-Z0-9-]*(?:\s+[^\s"\'>\/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?)*\s*>/s', $html, $open) !== 1) {
            return $html;
        }

        $start = strlen($open[0]);
        $end = strrpos($html, '</');

        if ($end === false || $end < $start) {
            return $html;
        }

        $inner = substr($html, $start, $end - $start);

        if ($header !== null) {
            $inner = '<div class="mb-6" data-test="header-widgets">'.$header.'</div>'.$inner;
        }

        if ($footer !== null) {
            $inner .= '<div class="mt-6" data-test="footer-widgets">'.$footer.'</div>';
        }

        return substr($html, 0, $start).$inner.substr($html, $end);
    }
}
