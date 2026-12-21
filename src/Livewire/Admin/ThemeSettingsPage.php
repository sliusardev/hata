<?php

namespace Hata\Livewire\Admin;

use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Actions\Concerns\InteractsWithActions;
use Hata\Actions\Contracts\HasActions;
use Hata\Contracts\HataUser;
use Hata\Forms\Concerns\InteractsWithForm;
use Hata\Forms\Form;
use Hata\Notifications\Notification;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Admin\PageWidgets;
use Hata\Themes\ThemeManifest;
use Hata\Themes\ThemeRepository;
use Hata\Themes\Themes;
use Hata\Themes\ThemeSettings;
use Hata\Themes\ThemeTexts;
use Hata\Widgets\Concerns\DrawsPageWidgets;
use Hata\Widgets\HasPageWidgets;
use Hata\Widgets\WidgetGrid;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A theme's settings page (`/admin/themes/{key}`): the shared form (`InteractsWithForm`) of the fields its manifest
 * declares, built by `ThemeSettings::form()` (a manifest with tabs gives one `Tabs`, `?tab=<manifest key>` opening a
 * tab), filled from the stored row and saved with one Save over every tab through `ThemeSettings::put()`, whose lock
 * and merge keep a value the form does not hold. Every request is authorized (`themes.manage`). Works for an inactive
 * theme, so its settings can be prepared before it goes live: the manifest is only read, the theme never put in use,
 * its `theme::` labels read from its lang files as data. A class rather than logic in the SFC: PHPStan doesn't
 * analyse SFC files (decision 32).
 *
 * @property-read ThemeManifest $theme
 * @property-read Form $form
 */
abstract class ThemeSettingsPage extends Component implements HasActions, HasPageWidgets
{
    use DrawsPageWidgets;
    use InteractsWithActions;
    use InteractsWithForm;

    #[Locked]
    public string $key = '';

    public function boot(): void
    {
        Gate::authorize('themes.manage');
    }

    /**
     * The settings run no actions of their own: only their lists' row actions (`field`).
     *
     * @param  array<string, mixed>  $context
     * @return list<Action|ActionGroup>
     */
    protected function placementActions(string $placement, array $context): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    protected function actionPlacements(): array
    {
        return ['field'];
    }

    public function mount(string $key): void
    {
        $this->key = $key;
        $this->form->fill(app(ThemeSettings::class)->all($this->theme));
    }

    /**
     * Validate every field of the form, in every tab, and store them into the theme's row; the page stays open.
     */
    public function save(): void
    {
        app(ThemeSettings::class)->put($this->theme, $this->form->getState());

        Notification::make()->title(__('hata::themes.settings_page.saved'))->success()->send();
    }

    /**
     * The theme of the page: listed, unbroken and with settings, else 404 (also when it went away since the page
     * opened).
     */
    #[Computed]
    public function theme(): ThemeManifest
    {
        $repository = app(ThemeRepository::class);
        $theme = $repository->isKey($this->key) ? $repository->find($this->key) : null;

        abort_if($theme === null || $theme->isBroken() || $theme->settings === [], 404);

        return $theme;
    }

    protected function makeForm(): Form
    {
        return app(ThemeSettings::class)->form($this->theme);
    }

    /**
     * The widgets a module aims at `pages.theme-settings` (`Hata::widgets()`), over and under the form, in two
     * columns; the page has none of its own.
     *
     * @return array{0: WidgetGrid|null, 1: WidgetGrid|null}
     */
    protected function widgetGrids(): array
    {
        $user = Auth::user();

        return app(PageWidgets::class)->grids($user instanceof HataUser ? $user : null, 'pages.theme-settings', [], [], 2, 2, fn (): array => []);
    }

    protected function formContext(): FormContext
    {
        $user = Auth::user();

        return new FormContext('themes.'.$this->key, null, $user instanceof HataUser ? $user : null, false);
    }

    /**
     * "Save and go" lands on the page itself when the address it was given is not this site's.
     */
    protected function formUrl(): string
    {
        return route('admin.pages.themes.settings', ['key' => $this->key]);
    }

    /**
     * The theme's name as its card shows it.
     */
    protected function themeName(): string
    {
        return (new ThemeTexts)->text($this->theme, $this->theme->name) ?? $this->key;
    }

    protected function isActive(): bool
    {
        return app(Themes::class)->activeKey() === $this->key;
    }

    protected function hasTabs(): bool
    {
        return $this->theme->settingTabs !== [];
    }
}
