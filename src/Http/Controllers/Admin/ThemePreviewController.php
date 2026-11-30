<?php

namespace Hata\Http\Controllers\Admin;

use Hata\Contracts\AdminUser;
use Hata\Http\Controllers\Controller;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Toast;
use Hata\Themes\ThemePreview;
use Hata\Themes\ThemeRepository;
use Hata\Themes\Themes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Starting and stopping the preview of a theme (ThemePreview): plain requests that redirect, posted by the themes page
 * and by the strip over the previewed site (a public page, which has no Livewire). Behind `themes.manage`.
 */
class ThemePreviewController extends Controller
{
    /**
     * Start the preview and open the site; refused back on the themes page ("could not be loaded" only when putting
     * it in use failed in this request, its reason then on its card; otherwise "not available"). The candidate's code is loaded in this request only, which then just redirects.
     */
    public function store(Request $request, ThemePreview $preview, ThemeRepository $repository, Themes $themes): RedirectResponse
    {
        $key = $request->input('key');
        $user = $request->user();
        $theme = is_string($key) && $repository->isKey($key) ? $repository->find($key) : null;
        $name = $theme === null ? null : ThemePreview::name($theme);

        if ($theme === null || ! $user instanceof AdminUser || ! $preview->start($user, $theme->key)) {
            Toast::danger($theme !== null && $themes->failedNow($theme->key) !== null
                ? __('hata::themes.preview.failed', ['name' => $name])
                : __('hata::themes.not_available'));

            return redirect()->route('admin.themes.index');
        }

        Toast::success(__('hata::themes.preview.started', ['name' => $name]));

        return redirect()->to(app(ContentLocales::class)->route('home'));
    }

    public function destroy(ThemePreview $preview): RedirectResponse
    {
        $preview->stop();
        Toast::success(__('hata::themes.preview.stopped'));

        return redirect()->route('admin.themes.index');
    }
}
