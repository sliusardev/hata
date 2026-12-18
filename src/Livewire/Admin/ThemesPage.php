<?php

namespace Hata\Livewire\Admin;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Notifications\Notification;
use Hata\Pages\Page;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Maintenance\ArtisanRunner;
use Hata\Support\Settings\SiteSettings;
use Hata\Tables\Actions\Action;
use Hata\Tables\Columns\ImageColumn;
use Hata\Tables\Columns\Layout\Split;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Hata\Themes\ThemeAssetPaths;
use Hata\Themes\ThemeManifest;
use Hata\Themes\ThemePreview;
use Hata\Themes\ThemeRepository;
use Hata\Themes\Themes;
use Hata\Themes\ThemeTexts;
use Hata\Themes\ThemeViews;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * The Themes page (`/admin/themes`, `admin.pages.themes`): Hata's own page, built as a site's page is
 * (`Hata\Pages\Page`): a card grid of the shared table, the built-in views first (`@builtin`) and then one card per
 * theme of the themes folder (`records()`), with Settings, Preview and Activate as record actions, and the asset
 * links card. Listing reads only each theme's manifest and folder (never its `functions.php`, `src/` or class), and a
 * theme's code is loaded only by Activate or Preview, for the one theme being put in use: two themes' code in one
 * request could declare one global function twice, which PHP cannot catch. Both then redirect, so nothing of the
 * admin renders after the theme's `boot()` and composers ran.
 *
 * @property-read array{key: string|null, state: string, reason: string|null, name: string|null} $active
 * @property-read array{key: string, hasAssets: bool, linked: bool}|null $assetLinks
 * @property-read array{key: string, name: string}|null $previewing
 */
final class ThemesPage extends Page
{
    /**
     * The key of the built-in views' card (never a theme's: a theme's key is lowercase letters, digits and hyphens).
     */
    public const string BUILTIN = '@builtin';

    /**
     * The kinds of page `ThemeViews::coverage()` reports on, in the order the cards list them.
     */
    public const array KINDS = ['entry', 'list', 'term', 'home', 'error', 'resource'];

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
     * A theme's texts read on this request (not part of the component's state).
     */
    private ?ThemeTexts $texts = null;

    /**
     * The cards read on this request, until a failure changes one.
     *
     * @var array<string, array<string, mixed>>|null
     */
    private ?array $cards = null;

    public function key(): string
    {
        return 'themes';
    }

    public function title(): string
    {
        return (string) __('hata::themes.title');
    }

    public function navigationIcon(): string
    {
        return 'swatch';
    }

    public function navigationGroup(): string
    {
        return 'administration';
    }

    public function navigationSort(): int
    {
        return 35;
    }

    public function permission(): string
    {
        return 'themes.manage';
    }

    public function perPage(): int
    {
        return 1000;
    }

    public function contentGrid(): string
    {
        return 'cards';
    }

    public function table(): array
    {
        return [
            ImageColumn::make('screenshot')
                ->label('hata::themes.columns.screenshot')
                ->imageWidth('100%')
                ->imageHeight('auto')
                ->extraImgAttributes(['class' => 'aspect-[3/2] object-cover'])
                ->placeholder(
                    static fn (Model $record): string => $record->getAttribute('builtin') === true ? 'hata' : 'swatch',
                    static fn (Model $record): ?string => $record->getAttribute('builtin') === true ? null : 'hata::themes.no_screenshot',
                ),
            Split::make([
                TextColumn::make('name')->label('hata::themes.columns.name')->weight('semibold'),
                TextColumn::make('active')
                    ->label('hata::themes.columns.active')
                    ->badge(['ok' => 'green', 'broken' => 'red'])
                    ->formatStateUsing(static fn (mixed $state): ?string => $state === null ? null : (string) __('hata::themes.active'))
                    ->grow(false),
            ]),
            TextColumn::make('meta')->label('hata::themes.columns.meta')->size('sm')->color('gray'),
            TextColumn::make('description')->label('hata::themes.columns.description')->size('sm')->wrap(),
            ViewColumn::make('problem')->label('hata::themes.columns.problem')->view('hata::partials.admin.themes.card-status'),
        ];
    }

    /**
     * The card in use has the accent ring (a stored theme that cannot be used has none: its card says why).
     */
    public function recordClasses(): Closure
    {
        return static fn (Model $record): ?string => $record->getAttribute('active') === 'ok' ? 'ring-2 ring-accent' : null;
    }

    public function recordActions(): array
    {
        return [
            Action::make('settings')
                ->label('hata::themes.actions.settings')
                ->icon('adjustments-horizontal')
                ->url(static fn (Model $record): ?string => $record->getAttribute('settings_url'))
                ->visible(static fn (Model $record): bool => $record->getAttribute('settings_url') !== null)
                ->button(),
            Action::make('preview')
                ->label('hata::themes.actions.preview')
                ->icon('eye')
                ->visible(static fn (Model $record): bool => $record->getAttribute('previewable') === true)
                ->action(fn (Model $record) => $this->startPreview((string) $record->getKey()))
                ->button(),
            Action::make('activate')
                ->label('hata::themes.actions.activate')
                ->color('primary')
                ->visible(static fn (Model $record): bool => $record->getAttribute('activatable') === true)
                ->requiresConfirmation()
                ->modalHeading('hata::themes.confirm.heading')
                ->modalDescription(static fn (Model $record): string => $record->getAttribute('builtin') === true
                    ? (string) __('hata::themes.confirm.builtin_text')
                    : (string) __('hata::themes.confirm.text', ['name' => (string) $record->getAttribute('name')]))
                ->modalSubmitActionLabel('hata::themes.confirm.submit')
                ->action(fn (Model $record) => $this->activate($record->getAttribute('builtin') === true ? '' : (string) $record->getKey()))
                ->button(),
        ];
    }

    public function mount(): void
    {
        // a preview of a theme that is gone or broken is inert on the site; it is dropped here
        app(ThemePreview::class)->forgetUnusable();

        // the "Activate" link of the preview strip opens the confirmation
        $activate = request()->query('activate');

        if (is_string($activate) && $activate !== '') {
            $card = $this->findListRecord($activate);

            if ($card === null || $card->getAttribute('activatable') !== true) {
                $this->refuse();

                return;
            }

            $this->confirmRowAction('activate', $activate);
        }
    }

    public function render(): View
    {
        return view('hata::admin.themes.index');
    }

    /**
     * The built-in views' card, then one card per theme of the folder, by key.
     *
     * @return array<string, array<string, mixed>>
     */
    public function records(): array
    {
        return $this->cards ??= $this->readCards();
    }

    /**
     * Whether the themes folder holds a theme.
     */
    public function hasThemes(): bool
    {
        return count($this->records()) > 1;
    }

    /**
     * Link each theme's `assets/` into `public/themes` (`hata:themes-link`). A theme that cannot be linked (no links on
     * the hosting, or files the web server should not serve) is still served by the app: a note, not an error.
     */
    public function linkAssets(): void
    {
        try {
            $exitCode = app(ArtisanRunner::class)->run('hata:themes-link')['exit_code'];
        } catch (Throwable) {
            $exitCode = 1;
        }

        clearstatcache();
        unset($this->assetLinks);
        $links = $this->assetLinks;

        $this->servedByApp = $exitCode !== 0 || ($links !== null && $links['hasAssets'] && ! $links['linked']);

        if (! $this->servedByApp) {
            Notification::make()->title(__('hata::themes.links.done'))->success()->send();
        }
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
     * The theme this user is previewing on the site (ThemePreview), or null.
     *
     * @return array{key: string, name: string}|null
     */
    #[Computed]
    public function previewing(): ?array
    {
        $key = app(ThemePreview::class)->key(request());
        $theme = $key === null ? null : app(ThemeRepository::class)->find($key);

        return $theme === null || $theme->isBroken() ? null : ['key' => $theme->key, 'name' => $this->text($theme, $theme->name) ?? $theme->key];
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

    /**
     * Make a theme the site's (`''` = the built-in views): the Activate action, after its confirmation. The theme is
     * put in use first, inside the guard, and refused with its reason when that fails; the stored setting changes
     * only after it succeeded.
     */
    private function activate(string $key): void
    {
        if ($key === '') {
            app(SiteSettings::class)->put([Themes::SETTING => null]);
            Notification::make()->title(__('hata::themes.activated_builtin'))->success()->send();
            $this->redirectRoute('admin.pages.themes', navigate: true);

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
            $this->cards = null;
            Notification::make()->title(__('hata::themes.activate_failed', ['name' => $this->text($theme, $theme->name)]))->danger()->send();

            return;
        }

        unset($this->failures[$key]);
        $themes->forgetFailure($key);
        app(SiteSettings::class)->put([Themes::SETTING => $key]);
        Notification::make()->title(__('hata::themes.activated', ['name' => $this->text($theme, $theme->name)]))->success()->send();

        // a fresh request draws the page: nothing of the admin renders after the theme's boot() and composers ran here
        $this->redirectRoute('admin.pages.themes', navigate: true);
    }

    /**
     * Start previewing a theme and open the site (the Preview action); refused back on this page, drawn afresh ("could
     * not be loaded" only when putting it in use failed in this request, its reason then on its card; otherwise "not
     * available"). The candidate's code is loaded in this request only, which then just redirects.
     */
    private function startPreview(string $key): void
    {
        $repository = app(ThemeRepository::class);
        $theme = $repository->isKey($key) ? $repository->find($key) : null;
        $user = Auth::user();
        $name = $theme === null ? null : ThemePreview::name($theme);

        if ($theme === null || ! $user instanceof HataUser || ! app(ThemePreview::class)->start($user, $theme->key)) {
            Notification::make()->title($theme !== null && app(Themes::class)->failedNow($theme->key) !== null
                ? __('hata::themes.preview.failed', ['name' => $name])
                : __('hata::themes.not_available'))->danger()->send();
            $this->redirectRoute('admin.pages.themes', navigate: true);

            return;
        }

        Notification::make()->title(__('hata::themes.preview.started', ['name' => $name]))->success()->send();

        // the public site has no Livewire: a full page load
        $this->redirect(app(ContentLocales::class)->route('home'));
    }

    /**
     * The cards: the built-in views first, then each theme as its manifest describes it.
     *
     * @return array<string, array<string, mixed>>
     */
    private function readCards(): array
    {
        $views = app(ThemeViews::class);
        $themes = app(Themes::class);
        $settingsPage = Route::has('admin.pages.themes.settings');
        $activeKey = $themes->activeKey();
        $previewingKey = $this->previewing['key'] ?? null;

        $cards = [self::BUILTIN => [
            'name' => (string) __('hata::themes.builtin.name'),
            'meta' => null,
            'description' => (string) __('hata::themes.builtin.description'),
            'screenshot' => null,
            'builtin' => true,
            'active' => $activeKey === null ? 'ok' : null,
            'problem' => null,
            'problem_kind' => null,
            'fallbacks' => [],
            'settings_url' => null,
            'previewable' => false,
            'activatable' => $activeKey !== null,
        ]];

        foreach (app(ThemeRepository::class)->all() as $theme) {
            $broken = $theme->isBroken();
            $failed = $broken ? null : ($this->failures[$theme->key] ?? $themes->failure($theme->key));
            $coverage = $broken ? [] : $views->coverage($theme);
            $isActive = $activeKey === $theme->key;
            $problem = $theme->broken ?? $failed;
            $meta = array_filter([
                $theme->version !== null ? (string) __('hata::themes.version', ['version' => $theme->version]) : null,
                $theme->author !== null ? (string) __('hata::themes.author', ['author' => $theme->author]) : null,
            ]);

            $cards[$theme->key] = [
                'name' => $this->text($theme, $theme->name) ?? $theme->key,
                'meta' => $meta === [] ? null : implode(' · ', $meta),
                'description' => $this->text($theme, $theme->description),
                'screenshot' => $this->screenshot($theme),
                'builtin' => false,
                'active' => $isActive ? ($problem === null ? 'ok' : 'broken') : null,
                'problem' => $problem,
                'problem_kind' => $theme->broken !== null ? 'broken' : ($failed !== null ? 'failed' : null),
                'fallbacks' => $broken ? [] : array_values(array_filter(self::KINDS, fn (string $kind): bool => ! ($coverage[$kind] ?? false))),
                'settings_url' => $settingsPage && $theme->settings !== [] && ! $broken ? route('admin.pages.themes.settings', ['key' => $theme->key]) : null,
                // ThemePreview::start() checks again, and refuses with the reason when the theme fails to boot
                'previewable' => ! $broken && ! $isActive && $theme->key !== $previewingKey,
                'activatable' => ! $broken && (! $isActive || $failed !== null),
            ];
        }

        return $cards;
    }

    /**
     * The theme of a key that is listed and not broken; null otherwise (not a key, no such folder, broken manifest).
     */
    private function usable(string $key): ?ThemeManifest
    {
        $theme = app(ThemeRepository::class)->find($key);

        return $theme === null || $theme->isBroken() ? null : $theme;
    }

    private function refuse(): void
    {
        Notification::make()->title(__('hata::themes.not_available'))->danger()->send();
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
     * A manifest text, a `theme::group.key` read from the theme's own lang files as data (ThemeTexts).
     */
    private function text(ThemeManifest $theme, ?string $text): ?string
    {
        return ($this->texts ??= new ThemeTexts)->text($theme, $text);
    }
}
