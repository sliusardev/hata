<?php

namespace Hata\Widgets;

use Illuminate\Contracts\Support\Htmlable;

/**
 * An admin screen that draws header and footer widgets (`Concerns\DrawsPageWidgets`): every Hata page
 * (`Hata\Pages\Page`), a resource's list, create and edit pages and a theme's settings page. The screen's view never
 * draws them itself: the shared page header (`<x-hata::admin.page-header>`) draws the header widgets under itself,
 * and the central area (`<x-hata::admin.content>`) the footer widgets after its content (and the header widgets at
 * its top when the view has no shared header), so a page with a view of its own gets its widgets with no call.
 */
interface HasPageWidgets
{
    /**
     * The header widgets' grid the first time it is asked in a render, else null (drawn already, or none).
     */
    public function drawHeaderWidgets(): ?Htmlable;

    /**
     * The footer widgets' grid the first time it is asked in a render, else null (drawn already, or none).
     */
    public function drawFooterWidgets(): ?Htmlable;
}
