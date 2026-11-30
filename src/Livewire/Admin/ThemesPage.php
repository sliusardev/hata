<?php

namespace Hata\Livewire\Admin;

use Flux\Flux;
use Hata\Support\Maintenance\ArtisanRunner;
use Hata\Support\Settings\SiteSettings;
use Hata\Support\Toast;
use Hata\Themes\ThemeAssetPaths;
use Hata\Themes\ThemeManifest;
use Hata\Themes\ThemeRepository;
use Hata\Themes\Themes;
use Hata\Themes\ThemeViews;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * The Themes page (`/admin/themes`): a card for the built-in views and one per theme of the themes folder, activating
 * one, and linking the themes' assets into `public/`. Listing reads only each theme's manifest and folder (never its
 * `functions.php`, `src/` or class), and a theme's code is loaded only by activate(), for the one theme being
 * activated: two themes' code in one request could declare one global function twice, which PHP cannot catch. A class
 * rather than logic in the SFC: PHPStan doesn't analyse SFC files (decision 32).
 *
 * @property-read list<array{key: string, name: string, description: string|null, version: string|null, author: string|null, screenshot: string|null, broken: string|null, failed: string|null, fallbacks: list<string>, settingsUrl: string|null}> $themes
 * @property-read array{key: string|null, state: string, reason: string|null, name: string|null} $active
 * @property-read array{key: string, hasAssets: bool, linked: bool}|null $assetLinks
 */
abstract class ThemesPage extends Component
{
    /**
     * The kinds of page `ThemeViews::coverage()` reports on, in the order the cards list them.
     */
    public const array KINDS = ['entry', 'list', 'term', 'home', 'error'];

    /**
     * The theme the open confirmation is about; '' for the built-in views.
     */
    #[Locked]
    public ?string $confirming = null;

    public bool $showActivateModal = false;

    /**
     * Why a theme could not be put in use when it was activated on this page: key => reason (English, technical).
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $failures = [];

    /**
     * Whether the last "Link assets" left the active theme's files to the app.
     */
    #[Locked]
    public bool $servedByApp = false;

    /**
     * Strings of a theme's `lang/` read on this request: "key|locale|group" => the group's lines.
     *
     * @var array<string, array<mixed>>
     */
    private array $themeStrings = [];

    public function mount(): void
    {
        $this->authorizeThemes();
    }

    public function confirmActivate(string $key): void
    {
        $this->authorizeThemes();

        if ($key !== '' && $this->usable($key) === null) {
            $this->refuse();

            return;
        }

        $this->confirming = $key;
        $this->showActivateModal = true;
    }

    public function cancelActivate(): void
    {
        $this->confirming = null;
        $this->showActivateModal = false;
    }

    /**
     * Make a theme the site's (`''` = the built-in views). The theme is put in use first, inside the guard, and refused
     * with its reason when that fails; the stored setting changes only after it succeeded.
     */
    public function activate(string $key): void
    {
        $this->authorizeThemes();
        $this->cancelActivate();

        if ($key === '') {
            app(SiteSettings::class)->put([Themes::SETTING => null]);
            Toast::success(__('hata::themes.activated_builtin'));
            $this->redirectRoute('admin.themes.index', navigate: true);

            return;
        }

        $theme = $this->usable($key);
        $themes = app(Themes::class);
        $using = $themes->using()?->key();

        // never a second theme's code in this request: listing and the admin load none, so this is only a safeguard
        if ($theme === null || ($using !== null && $using !== $key)) {
            $this->refuse();

            return;
        }

        if (! $themes->use($theme)) {
            $this->failures[$key] = $themes->failure($key) ?? '';
            Flux::toast(variant: 'danger', text: __('hata::themes.activate_failed', ['name' => $this->text($theme, $theme->name)]));

            return;
        }

        unset($this->failures[$key]);
        $themes->forgetFailure($key);
        app(SiteSettings::class)->put([Themes::SETTING => $key]);
        Toast::success(__('hata::themes.activated', ['name' => $this->text($theme, $theme->name)]));

        // a fresh request draws the page: nothing of the admin renders after the theme's boot() and composers ran here
        $this->redirectRoute('admin.themes.index', navigate: true);
    }

    /**
     * Link each theme's `assets/` into `public/themes` (`themes:link`). A theme that cannot be linked (no links on
     * the hosting, or files the web server should not serve) is still served by the app: a note, not an error.
     */
    public function linkAssets(): void
    {
        $this->authorizeThemes();

        try {
            $exitCode = app(ArtisanRunner::class)->run('themes:link')['exit_code'];
        } catch (Throwable) {
            $exitCode = 1;
        }

        clearstatcache();
        unset($this->assetLinks);
        $links = $this->assetLinks;

        $this->servedByApp = $exitCode !== 0 || ($links !== null && $links['hasAssets'] && ! $links['linked']);

        if (! $this->servedByApp) {
            Flux::toast(variant: 'success', text: __('hata::themes.links.done'));
        }
    }

    /**
     * Every theme of the folder, as its card shows it.
     *
     * @return list<array{key: string, name: string, description: string|null, version: string|null, author: string|null, screenshot: string|null, broken: string|null, failed: string|null, fallbacks: list<string>, settingsUrl: string|null}>
     */
    #[Computed]
    public function themes(): array
    {
        $views = app(ThemeViews::class);
        $themes = app(Themes::class);
        $settingsPage = Route::has('admin.themes.settings');
        $cards = [];

        foreach (app(ThemeRepository::class)->all() as $theme) {
            $failed = $theme->isBroken() ? null : ($this->failures[$theme->key] ?? $themes->failure($theme->key));
            $coverage = $theme->isBroken() ? [] : $views->coverage($theme);

            $cards[] = [
                'key' => $theme->key,
                'name' => $this->text($theme, $theme->name) ?? $theme->key,
                'description' => $this->text($theme, $theme->description),
                'version' => $theme->version,
                'author' => $theme->author,
                'screenshot' => $this->screenshot($theme),
                'broken' => $theme->broken,
                'failed' => $failed,
                'fallbacks' => $theme->isBroken() ? [] : array_values(array_filter(self::KINDS, fn (string $kind): bool => ! ($coverage[$kind] ?? false))),
                'settingsUrl' => $settingsPage && $theme->settings !== [] && ! $theme->isBroken() ? route('admin.themes.settings', ['key' => $theme->key]) : null,
            ];
        }

        return $cards;
    }

    /**
     * The stored theme and whether it can be used, never put in use here: `none` (the built-in views), `ok`, `missing`
     * (its folder is gone) or `broken` (its manifest threw or has the wrong shape, or putting it in use failed in the
     * last day: `Themes::failure()`).
     *
     * @return array{key: string|null, state: string, reason: string|null, name: string|null}
     */
    #[Computed]
    public function active(): array
    {
        $key = app(Themes::class)->activeKey();

        if ($key === null) {
            return ['key' => null, 'state' => 'none', 'reason' => null, 'name' => null];
        }

        $theme = app(ThemeRepository::class)->find($key);

        if ($theme === null) {
            return ['key' => $key, 'state' => 'missing', 'reason' => null, 'name' => $key];
        }

        // a failure recorded when the theme was last put in use (a public request's guard), read without booting it
        $reason = $theme->broken ?? app(Themes::class)->failure($key);

        return [
            'key' => $key,
            'state' => $reason !== null ? 'broken' : 'ok',
            'reason' => $reason,
            'name' => $this->text($theme, $theme->name) ?? $key,
        ];
    }

    /**
     * Whether the active theme has an `assets/` folder and whether `public/themes/<key>` links it; null without a
     * usable active theme.
     *
     * @return array{key: string, hasAssets: bool, linked: bool}|null
     */
    #[Computed]
    public function assetLinks(): ?array
    {
        $active = $this->active;

        if ($active['state'] !== 'ok' || $active['key'] === null) {
            return null;
        }

        $key = $active['key'];
        $path = app(ThemeRepository::class)->path($key);

        return [
            'key' => $key,
            'hasAssets' => is_dir($path.DIRECTORY_SEPARATOR.'assets'),
            'linked' => is_link(public_path('themes'.DIRECTORY_SEPARATOR.$key)),
        ];
    }

    protected function authorizeThemes(): void
    {
        Gate::authorize('themes.manage');
    }

    /**
     * The theme of a key that is listed and not broken; null otherwise (not a key, no such folder, broken manifest).
     */
    private function usable(string $key): ?ThemeManifest
    {
        $theme = app(ThemeRepository::class)->find($key);

        return $theme === null || $theme->isBroken() ? null : $theme;
    }

    /**
     * Whether a lang file holds nothing but data: no function, class, interface, trait or enum declared, no file
     * included, no `eval` and no object built. Requiring such a file runs no code of the theme beyond building the
     * array; any other file is not required and its texts show as written.
     */
    private function isPlainData(string $file): bool
    {
        $source = @file_get_contents($file);

        if ($source === false) {
            return false;
        }

        $forbidden = [T_FUNCTION, T_FN, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE, T_EVAL, T_NEW, T_HALT_COMPILER];

        try {
            foreach (token_get_all($source, TOKEN_PARSE) as $token) {
                if (is_array($token) && in_array($token[0], $forbidden, true)) {
                    return false;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    private function refuse(): void
    {
        $this->cancelActivate();
        Flux::toast(variant: 'danger', text: __('hata::themes.not_available'));
    }

    /**
     * The screenshot's address through the `theme.asset` route (never a raw path), with `?v=` its mtime; null when the
     * manifest names none, the name is not one the route serves, or the file is missing.
     */
    private function screenshot(ThemeManifest $theme): ?string
    {
        $path = $theme->screenshot === null ? '' : ltrim($theme->screenshot, '/');

        if (! ThemeAssetPaths::allowed($path)) {
            return null;
        }

        $file = $theme->path.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR.$path;
        $mtime = is_file($file) ? filemtime($file) : false;

        return $mtime === false ? null : route('theme.asset', ['key' => $theme->key, 'path' => $path, 'v' => $mtime]);
    }

    /**
     * A manifest text: a `theme::group.key` is looked up in the theme's own `lang/<locale>/<group>.php` (the interface
     * language, then the fallback), read as data in a guard of its own, without registering the theme's translations
     * or loading any of its code; shown as written when the line is missing or the file throws.
     */
    private function text(ThemeManifest $theme, ?string $text): ?string
    {
        if ($text === null || preg_match('/^theme::([a-z0-9_-]+)\.(.+)$/D', $text, $parts) !== 1) {
            return $text;
        }

        foreach (array_unique([app()->getLocale(), (string) config('app.fallback_locale')]) as $locale) {
            $line = Arr::get($this->themeStrings($theme, $locale, $parts[1]), $parts[2]);

            if (is_string($line) && $line !== '') {
                return $line;
            }
        }

        return $text;
    }

    /**
     * @return array<mixed>
     */
    private function themeStrings(ThemeManifest $theme, string $locale, string $group): array
    {
        $memo = "{$theme->key}|{$locale}|{$group}";

        if (isset($this->themeStrings[$memo])) {
            return $this->themeStrings[$memo];
        }

        $file = $theme->path.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.$locale.DIRECTORY_SEPARATOR.$group.'.php';
        $lines = [];

        if (preg_match('/^[A-Za-z_-]+$/D', $locale) === 1 && is_file($file) && $this->isPlainData($file)) {
            $level = ob_get_level();
            ob_start();

            try {
                $read = (static fn (string $file): mixed => require $file)($file);
                $lines = is_array($read) ? $read : [];
            } catch (Throwable) {
                $lines = [];
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }
        }

        return $this->themeStrings[$memo] = $lines;
    }
}
