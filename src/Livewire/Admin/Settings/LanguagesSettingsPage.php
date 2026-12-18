<?php

namespace Hata\Livewire\Admin\Settings;

use Closure;
use Hata\Actions\Settings\AddContentLocale;
use Hata\Actions\Settings\RemoveContentLocale;
use Hata\Actions\Settings\SetContentLocaleActive;
use Hata\Actions\Settings\SetContentLocalePrefix;
use Hata\Actions\Settings\SetDefaultContentLocale;
use Hata\Actions\Settings\SetDefaultLocalePrefixed;
use Hata\Actions\Settings\UpdateSiteSettings;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ContentLocaleException;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Notifications\Notification;
use Hata\Pages\SettingsPage;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\Language;
use Hata\Support\Localization\LanguageCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The Languages tab of Site settings (`/admin/settings/languages`, `admin.pages.languages-settings`): the site's
 * content languages (added from the catalogue, switched on and off, the default, each language's address prefix and
 * whether the default language's addresses carry it; each change is stored at once and reloads the page, see
 * `docs/specs/languages.md`) and, as the page's form saved with Save, the default interface language.
 *
 * Cost: on the page's own requests, the languages are read from the settings already applied (no query); the
 * catalogue is a file read once per process.
 *
 * @property-read list<array{language: Language, active: bool, default: bool, prefix: string, variants: list<string>}> $siteLanguages
 * @property-read list<Language> $catalogLanguages
 */
final class LanguagesSettingsPage extends SettingsPage
{
    /**
     * What the open confirmation is about: "off", "default" or "remove", and the language.
     */
    #[Locked]
    public string $languageAction = '';

    #[Locked]
    public string $languageCode = '';

    public bool $showLanguageModal = false;

    /**
     * "Use it for the admin and sign-in pages too" in the make-default confirmation.
     */
    public bool $languageAlsoInterface = true;

    public bool $showPrefixDefaultModal = false;

    /**
     * What the open switch confirmation turns the default language's prefix to, fixed when it opened, so the
     * dialog's text and the stored result always agree.
     */
    #[Locked]
    public ?bool $prefixDefaultTo = null;

    /**
     * The language whose address prefix the open dialog chooses, and the choice: its code or one of its variants.
     */
    #[Locked]
    public string $prefixCode = '';

    public string $prefixChoice = '';

    public bool $showPrefixModal = false;

    public function title(): string
    {
        return (string) __('hata::site_settings.languages.heading');
    }

    public function navigationIcon(): string
    {
        return 'language';
    }

    public function navigationSort(): int
    {
        return 20;
    }

    public function form(): array
    {
        return [
            Section::make('hata::site_settings.languages.interface_heading')
                ->description('hata::site_settings.languages.interface_description')
                ->schema([
                    Select::make('default_locale')
                        ->label('hata::site_settings.languages.default_locale')
                        ->options(config('hata.panel.interface_locales'))
                        ->required(),
                ]),
        ];
    }

    /**
     * The site's interface default, not the language of this request.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ['default_locale' => app(ContentLocales::class)->interfaceDefault()];
    }

    protected function persist(array $changed): void
    {
        app(UpdateSiteSettings::class)->handle($this->actor(), $changed);
    }

    public function render(): View
    {
        return view('hata::admin.settings.languages');
    }

    /**
     * The site's content languages, the default first.
     *
     * @return list<array{language: Language, active: bool, default: bool, prefix: string, variants: list<string>}>
     */
    #[Computed]
    public function siteLanguages(): array
    {
        $locales = app(ContentLocales::class);
        $catalog = app(LanguageCatalog::class);

        return array_map(fn (array $entry): array => [
            'language' => $locales->language($entry['code']),
            'active' => $entry['active'],
            'default' => $entry['code'] === $locales->defaultCode(),
            'prefix' => $entry['prefix'],
            'variants' => $catalog->variantsOf($entry['code']),
        ], $locales->entries());
    }

    /**
     * The catalogue languages that are not on the site yet, by their English name.
     *
     * @return list<Language>
     */
    #[Computed]
    public function catalogLanguages(): array
    {
        $locales = app(ContentLocales::class);

        return array_values(array_filter(app(LanguageCatalog::class)->all(), fn (Language $language): bool => ! $locales->has($language->code)));
    }

    public function addLanguage(AddContentLocale $addContentLocale, string $code): void
    {
        $this->changeLanguages(
            fn () => $addContentLocale->handle($this->actor(), $code),
            'hata::site_settings.languages.messages.added',
            $code,
        );
    }

    /**
     * Turn a language on at once; turning it off asks first, because its pages stop answering.
     */
    public function toggleLanguage(SetContentLocaleActive $setContentLocaleActive, string $code): void
    {
        if (app(ContentLocales::class)->isActive($code)) {
            $this->confirmLanguage('off', $code);

            return;
        }

        $this->changeLanguages(
            fn () => $setContentLocaleActive->handle($this->actor(), $code, true),
            'hata::site_settings.languages.messages.turned_on',
            $code,
        );
    }

    public function confirmLanguage(string $action, string $code): void
    {
        if (! in_array($action, ['off', 'default', 'remove'], true) || ! app(ContentLocales::class)->has($code)) {
            return;
        }

        $this->languageAction = $action;
        $this->languageCode = $code;
        $this->languageAlsoInterface = true;
        $this->showLanguageModal = true;
    }

    public function runLanguageAction(
        SetContentLocaleActive $setContentLocaleActive,
        SetDefaultContentLocale $setDefaultContentLocale,
        RemoveContentLocale $removeContentLocale,
    ): void {
        $action = $this->languageAction;
        $code = $this->languageCode;
        $this->showLanguageModal = false;
        $this->languageAction = '';
        $this->languageCode = '';

        if ($code === '') {
            return;
        }

        $actor = $this->actor();

        match ($action) {
            'off' => $this->changeLanguages(fn () => $setContentLocaleActive->handle($actor, $code, false), 'hata::site_settings.languages.messages.turned_off', $code),
            'default' => $this->changeLanguages(fn () => $setDefaultContentLocale->handle($actor, $code, $this->languageAlsoInterface), 'hata::site_settings.languages.messages.default_changed', $code),
            'remove' => $this->changeLanguages(fn () => $removeContentLocale->handle($actor, $code), 'hata::site_settings.languages.messages.removed', $code),
            default => null,
        };
    }

    /**
     * Showing or hiding the default language's code changes every one of its addresses, so either way asks first.
     */
    public function confirmPrefixDefault(): void
    {
        $this->prefixDefaultTo = ! app(ContentLocales::class)->prefixesDefault();
        $this->showPrefixDefaultModal = true;
    }

    public function setPrefixDefault(SetDefaultLocalePrefixed $setDefaultLocalePrefixed): void
    {
        $on = $this->prefixDefaultTo;
        $this->showPrefixDefaultModal = false;
        $this->prefixDefaultTo = null;

        if ($on === null) {
            return;
        }

        $locales = app(ContentLocales::class);
        $code = $locales->defaultCode();

        $this->changeLanguages(
            fn () => $setDefaultLocalePrefixed->handle($this->actor(), $on),
            $on ? 'hata::site_settings.languages.messages.prefix_default_on' : 'hata::site_settings.languages.messages.prefix_default_off',
            $code,
            ['prefix' => $locales->prefix($code)],
        );
    }

    /**
     * Open the "In addresses" dialog of a language that has variants to choose from.
     */
    public function editPrefix(string $code): void
    {
        if (! app(ContentLocales::class)->has($code) || app(LanguageCatalog::class)->variantsOf($code) === []) {
            return;
        }

        $this->prefixCode = $code;
        $this->prefixChoice = app(ContentLocales::class)->prefix($code);
        $this->showPrefixModal = true;
    }

    public function savePrefix(SetContentLocalePrefix $setContentLocalePrefix): void
    {
        $code = $this->prefixCode;
        $prefix = $this->prefixChoice;
        $this->showPrefixModal = false;
        $this->prefixCode = '';

        // Nothing to change: the dialog closes without storing, a message or a reload.
        if ($code === '' || $prefix === app(ContentLocales::class)->prefix($code)) {
            return;
        }

        $this->changeLanguages(
            fn () => $setContentLocalePrefix->handle($this->actor(), $code, $prefix),
            'hata::site_settings.languages.messages.prefix_changed',
            $code,
            ['prefix' => $prefix],
        );
    }

    /**
     * Run a change to the site's languages and reload the tab, so the whole page (and its language, when the
     * interface default changed) is rendered from the new settings. A refusal is a danger toast.
     *
     * @param  array<string, string>  $replace
     */
    private function changeLanguages(Closure $change, string $message, string $code, array $replace = []): void
    {
        $name = app(ContentLocales::class)->language($code)->name;

        try {
            $change();
        } catch (ContentLocaleException $exception) {
            unset($this->siteLanguages, $this->catalogLanguages);
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title(__($message, ['language' => $name, ...$replace]))->success()->send();

        // The page reloads from the stored settings; an unsaved choice in its field is dropped, so the leave-page
        // warning stays quiet on the redirect.
        $this->data['default_locale'] = $this->loaded['default_locale'] ?? $this->data['default_locale'] ?? null;
        $this->finished = true;

        $this->redirectRoute('admin.pages.languages-settings');
    }

    /**
     * The signed-in user the changes are made by (the page's guard has checked `settings.edit` for this request).
     */
    private function actor(): HataUser
    {
        $user = Auth::user();

        if (! $user instanceof HataUser) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
