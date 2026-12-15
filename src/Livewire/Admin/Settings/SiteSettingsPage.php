<?php

namespace Hata\Livewire\Admin\Settings;

use DateTimeZone;
use Hata\Actions\Settings\RemoveShareImage;
use Hata\Actions\Settings\SetShareImage;
use Hata\Actions\Settings\UpdateSiteSettings;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Models\Media;
use Hata\Pages\SettingsPage;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Seo\PageMeta;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * The General tab of Site settings (`/admin/settings/site`, `admin.pages.site-settings`): the site name, the timezone,
 * a description per active content language and the image for sharing. Everything is stored together or not at all:
 * a refused image rolls the other fields back. (The home page is its own content type, `HomeType`.)
 *
 * Cost: on the page's own requests, one query for the stored share image while filling, and one for the chosen
 * image's preview.
 *
 * @property-read Media|null $chosenImage
 */
final class SiteSettingsPage extends SettingsPage
{
    public function title(): string
    {
        return (string) __('hata::site_settings.site.heading');
    }

    public function navigationSort(): int
    {
        return 10;
    }

    public function form(): array
    {
        return [
            Section::make('hata::site_settings.site.heading')->schema([
                TextInput::make('site_name')->label('hata::site_settings.site.site_name')->helperText('hata::site_settings.site.site_name_description')->translatable()->required()->rules(['max:255']),
                Select::make('timezone')->label('hata::site_settings.site.timezone')->helperText('hata::site_settings.site.timezone_description')->options($this->timezones())->required(),
            ]),
            Section::make('hata::site_settings.seo.heading')->schema([
                Textarea::make('site_description')
                    ->label('hata::site_settings.seo.description_field')
                    ->helperText('hata::site_settings.seo.description')
                    ->placeholder('hata::site_settings.seo.description_placeholder')
                    ->translatable()
                    ->recommendedLength(160)
                    ->rules(['max:300']),
                MediaFile::make('og_image')
                    ->label('hata::site_settings.seo.image')
                    ->helperText('hata::site_settings.seo.image_hint')
                    ->accept('image')
                    ->extensions(PageMeta::IMAGE_EXTENSIONS),
                Placeholder::make('og_image_preview')->blade('hata::partials.admin.settings.share-image'),
            ]),
        ];
    }

    /**
     * A description per active content language only; an off language's text is kept as stored (`persist()`).
     */
    protected function makeForm(): Form
    {
        return parent::makeForm()->languagesUsing(fn (): array => app(ContentLocales::class)->active());
    }

    /**
     * The share image's file only while it still exists and has a shareable format.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['og_image'] = $this->storedShareImage()?->id;
        $data['site_name'] = $this->siteNames();

        return $data;
    }

    /**
     * The share image through its actions (the file's checks, its usage), the rest through `UpdateSiteSettings`;
     * a changed description replaces the active languages' texts and keeps the others'.
     */
    protected function persist(array $changed): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        if (array_key_exists('og_image', $changed)) {
            if ($changed['og_image'] === null) {
                app(RemoveShareImage::class)->handle($actor);
            } else {
                try {
                    app(SetShareImage::class)->handle($actor, (int) $changed['og_image']);
                } catch (ValidationException|AuthorizationException) {
                    throw ValidationException::withMessages(['data.og_image' => __('hata::media.picker.invalid')]);
                }
            }
        }

        if (array_key_exists('site_description', $changed)) {
            $changed['site_description'] = $this->descriptions($changed['site_description']);
        }

        if (array_key_exists('site_name', $changed)) {
            // the default language's name is `app.name` (the admin, sign-in pages and emails); every language's,
            // the default one's too, is kept in `site_names`, so a later change of the default language keeps them
            $given = is_array($changed['site_name']) ? $changed['site_name'] : [];
            $changed['site_names'] = $this->perLanguage('hata.seo.site_names', $given);
            $changed['site_name'] = trim((string) ($given[app(ContentLocales::class)->defaultCode()] ?? '')) ?: null;
        }

        $rest = array_diff_key($changed, ['og_image' => true]);

        if ($rest === []) {
            return;
        }

        app(UpdateSiteSettings::class)->handle($actor, $rest);
    }

    /**
     * The file chosen in the form, for the preview: a picked id that differs from the stored one is trusted only when
     * the user may browse the library (as `SetShareImage` requires).
     */
    #[Computed]
    public function chosenImage(): ?Media
    {
        $id = $this->data['og_image'] ?? null;

        if (! is_numeric($id) || (int) $id < 1) {
            return null;
        }

        $user = Auth::user();

        if (! $user instanceof HataUser || ! $user->can('viewAny', Media::class)) {
            return $this->storedShareImage();
        }

        $media = Media::query()->find((int) $id);

        return $media !== null && PageMeta::isShareable($media) ? $media : null;
    }

    /**
     * Every PHP timezone, its label with spaces for underscores.
     *
     * @return array<string, string>
     */
    private function timezones(): array
    {
        $timezones = [];

        foreach (DateTimeZone::listIdentifiers() as $timezone) {
            $timezones[$timezone] = str_replace('_', ' ', $timezone);
        }

        return $timezones;
    }

    /**
     * The stored descriptions with the active languages' replaced by the form's (a blank one removed); null when none
     * is left.
     *
     * @return array<string, string>|null
     */
    private function descriptions(mixed $given): ?array
    {
        return $this->perLanguage('hata.seo.description', is_array($given) ? $given : []);
    }

    /**
     * The site's name per active content language as the form shows it: the one stored for the language, else, for
     * the default language, `app.name`.
     *
     * @return array<string, string>
     */
    private function siteNames(): array
    {
        $locales = app(ContentLocales::class);
        $stored = config('hata.seo.site_names');
        $names = [];

        foreach ($locales->active() as $language) {
            $name = is_array($stored) ? ($stored[$language->code] ?? null) : null;
            $names[$language->code] = is_string($name) && $name !== '' ? $name : ($language->code === $locales->defaultCode() ? (string) config('app.name') : '');
        }

        return $names;
    }

    /**
     * A per-language map stored at the config path with the active languages' texts replaced by the given ones (a
     * blank one removed) and the others' kept; null when none is left.
     *
     * @param  array<array-key, mixed>  $given
     * @return array<string, string>|null
     */
    private function perLanguage(string $config, array $given): ?array
    {
        $stored = config($config);
        $merged = is_array($stored) ? $stored : [];

        foreach (app(ContentLocales::class)->active() as $language) {
            unset($merged[$language->code]);

            $text = trim((string) ($given[$language->code] ?? ''));

            if ($text !== '') {
                $merged[$language->code] = $text;
            }
        }

        return $merged === [] ? null : $merged;
    }

    /**
     * The share image as stored, when the file still exists and has a shareable format.
     */
    private function storedShareImage(): ?Media
    {
        $id = config('hata.seo.image');
        $media = is_numeric($id) ? Media::query()->find((int) $id) : null;

        return $media !== null && PageMeta::isShareable($media) ? $media : null;
    }
}
