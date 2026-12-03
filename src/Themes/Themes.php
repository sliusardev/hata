<?php

namespace Hata\Themes;

use Hata\Support\Settings\SiteSettings;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\View\FileViewFinder;
use Livewire\Livewire;
use Throwable;
use UnexpectedValueException;
use WeakMap;

/**
 * Which theme a request uses, and putting it in use (scoped: decided once per request, lazily, on the first call that
 * needs it). The stored setting `theme` names it; it comes with the site settings already loaded, so deciding costs
 * no query and no folder scan. Putting a theme in use runs inside a guard: whatever it throws leaves the site on the
 * built-in views, logged once a day per theme and reason. At most one theme's code is in use: the `theme` view and
 * translation namespaces point at the last theme put in use, and each theme's autoloader maps only its own namespace.
 */
final class Themes
{
    public const string SETTING = 'theme';

    /**
     * Where the `theme` translation namespace points after a failed theme when no theme had it before: a folder that
     * does not exist, so a later `__('theme::…')` never reads the failed theme's files.
     */
    public const string INERT_LANG_PATH = __DIR__.DIRECTORY_SEPARATOR.'no-theme'.DIRECTORY_SEPARATOR.'lang';

    /**
     * How long one failure (theme and reason) stays logged, so a broken active theme writes one line a day, not one
     * per request.
     */
    private const int LOG_SECONDS = 86400;

    /**
     * Where the readable reason of the last failure to put a theme in use is kept (`<prefix><key>`, a day), so the themes
     * page can say why the stored theme is not in use without booting it. Written only on the failure path; read only
     * by the admin.
     */
    public const string FAILURE_CACHE_PREFIX = 'hata.theme_failure.';

    /**
     * The `src/` folder of every theme namespace an autoloader was registered for in this process, so a theme put in
     * use again (another request of a long-running process, a test) registers no second autoloader.
     *
     * @var array<string, string> namespace prefix => folder
     */
    private static array $sources = [];

    /**
     * The view factories the `$theme` composer is registered on.
     *
     * @var WeakMap<Factory, true>|null
     */
    private static ?WeakMap $composed = null;

    private bool $decided = false;

    private ?ThemeManifest $current = null;

    /**
     * The key of the theme previewed in this request (ThemePreview), once decided; null when the stored theme is used.
     */
    private ?string $previewKey = null;

    private bool $resolved = false;

    private ?ActiveTheme $inUse = null;

    /**
     * The theme the `theme` namespaces point at now: the last one use() succeeded with.
     */
    private ?ActiveTheme $using = null;

    /**
     * Themes booted in this request, so one put in use again only gets its namespaces back.
     *
     * @var array<string, ActiveTheme>
     */
    private array $booted = [];

    /**
     * Why a theme could not be put in use in this request.
     *
     * @var array<string, string> key => reason
     */
    private array $failed = [];

    public function __construct(
        private readonly ThemeRepository $repository,
        private readonly SiteSettings $settings,
    ) {}

    /**
     * The stored setting `theme` when it is a key, else null.
     */
    public function activeKey(): ?string
    {
        $key = $this->settings->value(self::SETTING);

        return $this->repository->isKey($key) ? $key : null;
    }

    /**
     * The theme this request uses: the one the user previews (ThemePreview, a listed and unbroken theme), else the
     * stored one; null for the built-in views, also when the theme is missing, broken or failed to be put in use. A
     * previewed theme that fails to be put in use leaves the request on the built-in views, not the stored theme:
     * part of its code may already be loaded.
     */
    public function current(): ?ThemeManifest
    {
        if (! $this->decided) {
            $this->decided = true;
            $this->current = $this->decide();
        }

        return $this->current !== null && ! isset($this->failed[$this->current->key]) ? $this->current : null;
    }

    /**
     * current() put in use, or null.
     */
    public function inUse(): ?ActiveTheme
    {
        if (! $this->resolved) {
            $this->resolved = true;
            $theme = $this->current();
            $this->inUse = $theme !== null && $this->use($theme) ? $this->using : null;
        }

        return $this->inUse;
    }

    /**
     * The theme the `theme` namespaces point at now (what every `theme::` view receives as `$theme`).
     */
    public function using(): ?ActiveTheme
    {
        return $this->using;
    }

    /**
     * The theme the user previews in this request, whether or not it could be put in use (a theme that fails to boot
     * leaves the page on the built-in views, still marked as a preview); null without a preview.
     */
    public function previewed(): ?ThemeManifest
    {
        $this->inUse();

        return $this->previewKey !== null ? $this->current : null;
    }

    /**
     * Why putting a theme in use failed in this request; null when it did not fail or was not tried. Unlike failure()
     * it never answers a failure recorded by an earlier request.
     */
    public function failedNow(string $key): ?string
    {
        return $this->failed[$key] ?? null;
    }

    /**
     * The previewed theme when this request is drawn by it (put in use); null otherwise, also for the stored theme.
     */
    public function previewing(): ?ThemeManifest
    {
        $theme = $this->inUse();

        return $theme !== null && $this->previewKey !== null && $theme->key() === $this->previewKey ? $this->current : null;
    }

    /**
     * Why the stored theme is not in use, for the admin; null when it is, or when none is stored. While another theme
     * is previewed the stored one was never tried in this request, so its reason is decided on its own, without
     * putting it in use: its folder gone, its manifest broken, or a failure recorded in the last day.
     */
    public function brokenReason(): ?string
    {
        $key = $this->activeKey();

        if ($key === null) {
            return null;
        }

        $this->current();

        if ($this->previewKey !== null) {
            $theme = $this->repository->find($key);

            return $theme === null ? self::missingReason($key) : ($theme->broken ?? $this->failure($key));
        }

        $this->inUse();

        return $this->failed[$key] ?? null;
    }

    /**
     * Why putting that theme in use failed in this request (use() returned false); null when it did not fail or was
     * not tried. Else the reason recorded by a failed request of the last day
     * (a public request whose guard refused the theme). Unlike brokenReason() it puts nothing in use.
     */
    public function failure(string $key): ?string
    {
        if (isset($this->failed[$key])) {
            return $this->failed[$key];
        }

        try {
            $recorded = Cache::get(self::FAILURE_CACHE_PREFIX.$key);
        } catch (Throwable) {
            return null;
        }

        return is_string($recorded) && $recorded !== '' ? $recorded : null;
    }

    /**
     * Drop the recorded failure of a theme: the themes page calls it after the theme was put in use again (activated).
     * Not done on every successful use(), so a healthy public request writes nothing to the cache.
     */
    public function forgetFailure(string $key): void
    {
        try {
            Cache::forget(self::FAILURE_CACHE_PREFIX.$key);
        } catch (Throwable) {
            // the record expires within a day anyway
        }
    }

    /**
     * A view of the theme in use threw while rendering and the page was answered with the built-in view: logged once
     * a day per theme, view and reason. The theme stays in use for its other views.
     */
    public function renderFailed(string $view, Throwable $e): void
    {
        $key = $this->using?->key() ?? 'unknown';
        $reason = trim((string) preg_replace('/\s+/', ' ', $e->getMessage())) ?: $e::class;

        $this->warnOnce($key, $view.' '.$reason, "Theme \"{$key}\" could not render {$view}: {$reason}");
    }

    /**
     * Put a theme in use: its views and translations as the `theme` namespaces (replacing a previous theme's), its
     * `src/` autoloaded as `Themes\<StudlyKey>\`, its `functions.php` required, its class built and booted. False,
     * logged once, when the manifest is broken or anything throws; the namespaces are then put back as they were.
     */
    public function use(ThemeManifest $theme): bool
    {
        if (isset($this->failed[$theme->key])) {
            return false;
        }

        $reason = $theme->broken ?? $this->codeWithoutNamespace($theme);

        if ($reason !== null) {
            $this->fail($theme->key, $reason);

            return false;
        }

        return $this->guard($theme);
    }

    private static function missingReason(string $key): string
    {
        return "The theme \"{$key}\" is not in the themes folder.";
    }

    private function decide(): ?ThemeManifest
    {
        $key = $this->activeKey();

        // resolved here, not held: it reads the request's session
        $preview = app(ThemePreview::class)->key(request());

        if ($preview !== null && $preview !== $key) {
            $theme = $this->repository->find($preview);

            // a previewed theme that is gone or broken is ignored (the themes page drops it from the session)
            if ($theme !== null && ! $theme->isBroken()) {
                $this->previewKey = $preview;

                return $theme;
            }
        }

        if ($key === null) {
            return null;
        }

        $theme = $this->repository->find($key);

        if ($theme === null) {
            $this->fail($key, self::missingReason($key));

            return null;
        }

        if ($theme->broken !== null) {
            $this->fail($key, $theme->broken);

            return null;
        }

        return $theme;
    }

    /**
     * The whole of putting a theme in use, inside one try.
     */
    private function guard(ThemeManifest $theme): bool
    {
        $finder = View::getFinder();
        $views = $finder instanceof FileViewFinder ? ($finder->getHints()['theme'] ?? null) : null;
        $lang = Lang::getLoader()->namespaces()['theme'] ?? null;

        try {
            $this->registerNamespaces($theme, replacing: $views !== null);

            if (! isset($this->booted[$theme->key])) {
                $this->registerAutoloader($theme);
                $this->requireFunctions($theme);
                $this->booted[$theme->key] = new ActiveTheme($theme, $this->bootClass($theme));
            }

            $this->using = $this->booted[$theme->key];
            $this->composeThemeViews();

            return true;
        } catch (Throwable $e) {
            try {
                View::replaceNamespace('theme', $views ?? []);
                View::getFinder()->flush();

                Lang::addNamespace('theme', $lang ?? self::INERT_LANG_PATH);
            } catch (Throwable) {
                // the theme is refused either way
            }

            $this->fail($theme->key, trim((string) preg_replace('/\s+/', ' ', $e->getMessage())) ?: $e::class);

            return false;
        }
    }

    /**
     * A theme's code lives in `Themes\<StudlyKey>\`, and a namespace cannot start with a digit: such a key is fine
     * for a theme of templates only.
     */
    private function codeWithoutNamespace(ThemeManifest $theme): ?string
    {
        if (! ctype_digit($theme->key[0])) {
            return null;
        }

        return $theme->class !== null || is_dir($theme->path.DIRECTORY_SEPARATOR.'src')
            ? 'A theme with code (a "class" or src/) needs a key that starts with a letter.'
            : null;
    }

    private function registerNamespaces(ThemeManifest $theme, bool $replacing): void
    {
        View::replaceNamespace('theme', $theme->path);

        if ($replacing) {
            // the finder remembers where it found a view; a previous theme's answers must not stick
            View::getFinder()->flush();
        }

        Lang::addNamespace('theme', $theme->path.DIRECTORY_SEPARATOR.'lang');

        // the theme's own Livewire components, the namespace `theme` (UseThemeForLivewire for their updates)
        Livewire::addNamespace('theme', viewPath: $theme->path.DIRECTORY_SEPARATOR.'livewire');
    }

    private function registerAutoloader(ThemeManifest $theme): void
    {
        $source = $theme->path.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR;

        if (! is_dir($source)) {
            return;
        }

        $prefix = 'Themes\\'.Str::studly($theme->key).'\\';

        if (! isset(self::$sources[$prefix])) {
            spl_autoload_register(static function (string $class) use ($prefix): void {
                if (! str_starts_with($class, $prefix) || ! isset(self::$sources[$prefix])) {
                    return;
                }

                $relative = substr($class, strlen($prefix));

                // a class name never holds a dot or a slash, so nothing outside src/ is ever required
                if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D', $relative) !== 1) {
                    return;
                }

                $file = self::$sources[$prefix].str_replace('\\', DIRECTORY_SEPARATOR, $relative).'.php';

                if (is_file($file)) {
                    require_once $file;
                }
            });
        }

        self::$sources[$prefix] = $source;
    }

    private function requireFunctions(ThemeManifest $theme): void
    {
        $file = $theme->path.DIRECTORY_SEPARATOR.'functions.php';

        if (is_file($file)) {
            (static function (string $file): void {
                require_once $file;
            })($file);
        }
    }

    private function bootClass(ThemeManifest $theme): ?Theme
    {
        $class = $theme->class;

        if ($class === null) {
            return null;
        }

        if (! is_subclass_of($class, Theme::class)) {
            throw new UnexpectedValueException("The theme class \"{$class}\" does not exist or does not extend ".Theme::class.'.');
        }

        $instance = new $class($theme);
        $instance->boot();

        return $instance;
    }

    /**
     * `$theme` for every `theme::` view, registered once per view factory; it asks the request's instance when the
     * view is drawn, so a long-running process never hands one request's theme to the next.
     */
    private function composeThemeViews(): void
    {
        $factory = app(Factory::class);
        self::$composed ??= new WeakMap;

        if (isset(self::$composed[$factory])) {
            return;
        }

        self::$composed[$factory] = true;
        $factory->composer('theme::*', function (\Illuminate\Contracts\View\View $view): void {
            $view->with('theme', app(self::class)->using());
        });
    }

    /**
     * One cache record is both the readable reason (failure()) and the once-a-day marker of the log line: a request
     * that fails for the reason already recorded reads it and writes nothing, so a broken active theme costs one
     * cache read per request, not a write.
     */
    private function fail(string $key, string $reason): void
    {
        if (isset($this->failed[$key])) {
            return;
        }

        $this->failed[$key] = $reason;

        $this->recordOnce(self::FAILURE_CACHE_PREFIX.$key, $reason, "Theme \"{$key}\" is not in use: {$reason}");
    }

    private function warnOnce(string $key, string $reason, string $message): void
    {
        $this->recordOnce('hata.theme_broken.'.$key.'.'.md5($reason), $reason, $message);
    }

    /**
     * Log the message unless the record already holds this reason; then (re)write the record for a day. On a failure
     * path only, never on a healthy request.
     */
    private function recordOnce(string $cacheKey, string $reason, string $message): void
    {
        try {
            $recorded = Cache::get($cacheKey);
        } catch (Throwable) {
            $recorded = null;
        }

        if ($recorded === $reason) {
            return;
        }

        try {
            Cache::put($cacheKey, $reason, self::LOG_SECONDS);
        } catch (Throwable) {
            // the page then shows manifest-level problems only, and the line may be logged again
        }

        Log::warning($message);
    }
}
