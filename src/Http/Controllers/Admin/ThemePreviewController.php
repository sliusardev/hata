<?php

namespace Hata\Http\Controllers\Admin;

use Hata\Http\Controllers\Controller;
use Hata\Notifications\Notification;
use Hata\Support\Localization\ContentLocales;
use Hata\Themes\ThemePreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

/**
 * Stopping the preview of a theme (ThemePreview): a plain request that redirects, posted by the Themes page and by the
 * strip over the previewed site (a public page, which has no Livewire). Behind `themes.manage`. A preview starts with
 * the Preview action of a theme's card (`Hata\Livewire\Admin\ThemesPage`).
 */
class ThemePreviewController extends Controller
{
    /**
     * End the preview and go back to the Themes page (the site's home when a site removed that page).
     */
    public function __invoke(ThemePreview $preview): RedirectResponse
    {
        $preview->stop();
        Notification::make()->title(__('hata::themes.preview.stopped'))->success()->send();

        return Route::has('admin.pages.themes')
            ? redirect()->route('admin.pages.themes')
            : redirect()->to(app(ContentLocales::class)->route('home'));
    }
}
