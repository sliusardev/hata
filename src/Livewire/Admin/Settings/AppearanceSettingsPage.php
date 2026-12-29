<?php

namespace Hata\Livewire\Admin\Settings;

use Hata\Actions\Settings\RemoveLogo;
use Hata\Actions\Settings\SetLogo;
use Hata\Actions\Settings\SettingImage;
use Hata\Actions\Settings\UpdateSiteSettings;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Radio;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Livewire\Admin\Settings\Concerns\KeepsTextsPerLanguage;
use Hata\Models\Media;
use Hata\Notifications\Notification;
use Hata\Pages\SettingsPage;
use Hata\Support\Auth\AuthPage;
use Hata\Support\ColorScheme\ColorScheme;
use Hata\Support\Media\MediaAcceptance;
use Hata\Support\Settings\SiteLogo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;

/**
 * The Appearance tab of Site settings (`/admin/settings/appearance`, `admin.pages.appearance-settings`): a logo per
 * theme (library images, SVG allowed), the look of the sign-in pages (a layout, a picture, and a heading and text per
 * content language shown for "Split" only) and the colour scheme of the admin and the sign-in pages: a preset or a company
 * colour with a base gray (shown for "Custom" only, without a request), and the tinted sidebar (not for "Neutral").
 *
 * Logos and colours are stored together or not at all: a refused logo (its file, its format, `media.view` for a new
 * one, checked by `SetLogo`) rolls the colours back, with the error on its slot. Choosing "Custom" stores the company
 * colour and the gray with it, so the scheme never half-follows the config. A logo whose file is gone shows "The logo
 * file is missing." with a Remove that applies at once.
 *
 * The page previews before Save: each logo slot shows the file chosen in it (`chosenLogos`), and the inline `<style>`
 * of the scheme in the form (`previewCss()`) overrides the saved one while the page is open.
 *
 * Cost on the page's own requests: the stored logos are the request's one `SiteLogo` query; a logo picked and not yet
 * saved, one query for both slots. A change of the colours asks the page for the new CSS once (debounced in the
 * browser, a renderless call: no render, no query); picking a logo re-renders the page once for its preview.
 *
 * @property-read array<string, Media|null> $chosenLogos
 */
final class AppearanceSettingsPage extends SettingsPage
{
    use KeepsTextsPerLanguage;

    /**
     * @var list<string>
     */
    private const array LOGO_FIELDS = ['logo_light', 'logo_dark'];

    public function title(): string
    {
        return (string) __('hata::site_settings.appearance.heading');
    }

    public function navigationIcon(): string
    {
        return 'swatch';
    }

    public function navigationSort(): int
    {
        return 60;
    }

    public function form(): array
    {
        $schemes = [];

        foreach ([...array_keys(ColorScheme::PRESETS), ColorScheme::CUSTOM] as $key) {
            $schemes[$key] = "hata::site_settings.colors.schemes.{$key}";
        }

        $grays = [];

        foreach (array_keys(ColorScheme::GRAYS) as $gray) {
            $grays[$gray] = "hata::site_settings.colors.grays.{$gray}";
        }

        $custom = "\$get('color_scheme') === '".ColorScheme::CUSTOM."'";

        $layouts = [];

        foreach (AuthPage::LAYOUTS as $layout) {
            $layouts[$layout] = "hata::site_settings.auth.layouts.{$layout}";
        }

        $split = "\$get('auth_layout') === 'split'";

        return [
            Section::make('hata::site_settings.logo.heading')->description('hata::site_settings.logo.description')->columns(['sm' => 2])->schema([
                Placeholder::make('logo_preview_light')->label('hata::site_settings.logo.light')->blade('hata::partials.admin.settings.logo-preview'),
                Placeholder::make('logo_preview_dark')->label('hata::site_settings.logo.dark')->blade('hata::partials.admin.settings.logo-preview'),
                $this->logoField('light'),
                $this->logoField('dark'),
                Toggle::make('logo_hide_name')
                    ->label('hata::site_settings.logo.hide_name')
                    ->helperText('hata::site_settings.logo.hide_name_hint')
                    ->columnSpan('full'),
                Placeholder::make('logo_requirements')->blade('hata::partials.admin.settings.logo-requirements')->columnSpan('full'),
            ]),
            Section::make('hata::site_settings.auth.heading')->description('hata::site_settings.auth.description')->schema([
                Radio::make('auth_layout')
                    ->label('hata::site_settings.auth.layout')
                    ->options($layouts)
                    ->cards()
                    ->columns(['default' => 1, 'sm' => 3])
                    ->optionPreview('hata::partials.admin.settings.auth-layout-drawing')
                    ->required(),
                MediaFile::make('auth_image')
                    ->label('hata::site_settings.auth.image')
                    ->helperText('hata::site_settings.auth.image_hint')
                    ->accept('image')
                    ->extensions(AuthPage::IMAGE_EXTENSIONS),
                TextInput::make('auth_heading')
                    ->label('hata::site_settings.auth.title')
                    ->helperText('hata::site_settings.auth.title_hint')
                    ->translatable()
                    ->maxLength(80)
                    ->visibleJs($split),
                Textarea::make('auth_text')
                    ->label('hata::site_settings.auth.text')
                    ->translatable()
                    ->maxLength(300)
                    ->visibleJs($split),
            ]),
            Section::make('hata::site_settings.colors.heading')->description('hata::site_settings.colors.description')->columns(['sm' => 2])->schema([
                Radio::make('color_scheme')
                    ->label('hata::site_settings.colors.heading')
                    ->label(false)
                    ->options($schemes)
                    ->cards()
                    ->columns(['default' => 2, 'sm' => 3])
                    ->swatches($this->schemeSwatches())
                    ->required()
                    ->columnSpan('full'),
                ColorPicker::make('color_accent')
                    ->label('hata::site_settings.colors.accent')
                    ->helperText('hata::site_settings.colors.accent_description')
                    ->rules(['required_if:data.color_scheme,'.ColorScheme::CUSTOM])
                    ->visibleJs($custom),
                Select::make('color_gray')
                    ->label('hata::site_settings.colors.gray')
                    ->helperText('hata::site_settings.colors.gray_description')
                    ->options($grays)
                    ->required()
                    ->visibleJs($custom),
                Toggle::make('color_tint_sidebar')
                    ->label('hata::site_settings.colors.tint_sidebar')
                    ->helperText('hata::site_settings.colors.tint_sidebar_description')
                    ->hiddenJs("\$get('color_scheme') === 'neutral'")
                    ->columnSpan('full'),
                Placeholder::make('color_preview')->blade('hata::partials.admin.settings.color-preview')->columnSpan('full'),
            ]),
        ];
    }

    /**
     * The logos and the sign-in pages' picture are the files chosen (a setting whose file is gone opens an empty slot); a company colour that is not
     * one yet opens as Hata's blue.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach (SiteLogo::VARIANTS as $variant) {
            $data["logo_{$variant}"] = SiteLogo::own($variant)?->id;
        }

        $data['auth_layout'] = app(AuthPage::class)->layout();
        $data['auth_image'] = app(AuthPage::class)->image()?->id;

        $data['color_accent'] = ColorScheme::isHexColor($data['color_accent'] ?? null) ? $data['color_accent'] : '#2563eb';

        return $data;
    }

    /**
     * Choosing the custom scheme stores its company colour and gray with it, so the scheme never half-follows the config.
     */
    protected function changedData(array $data): array
    {
        $changed = parent::changedData($data);

        if (($changed['color_scheme'] ?? null) !== ColorScheme::CUSTOM) {
            return $changed;
        }

        foreach (['color_accent', 'color_gray'] as $key) {
            if (! array_key_exists($key, $changed)) {
                $changed[$key] = $data[$key] ?? null;
            }
        }

        return $changed;
    }

    /**
     * The logos through `SetLogo`/`RemoveLogo` and the sign-in pages' picture through `SettingImage` (the file's checks, its usage), the rest through
     * `UpdateSiteSettings`, inside the save's one transaction: a refused logo rolls everything back.
     */
    protected function persist(array $changed): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        foreach (self::LOGO_FIELDS as $field) {
            if (! array_key_exists($field, $changed)) {
                continue;
            }

            $variant = substr($field, 5);

            if ($changed[$field] === null) {
                app(RemoveLogo::class)->handle($actor, $variant);

                continue;
            }

            try {
                app(SetLogo::class)->handle($actor, $variant, (int) $changed[$field]);
            } catch (ValidationException|AuthorizationException) {
                throw ValidationException::withMessages(["data.{$field}" => __('hata::media.picker.invalid')]);
            }
        }

        if (array_key_exists('auth_image', $changed)) {
            $this->persistAuthImage($actor, $changed['auth_image'] === null ? null : (int) $changed['auth_image']);
        }

        foreach (['auth_heading' => 'heading', 'auth_text' => 'text'] as $key => $config) {
            if (array_key_exists($key, $changed)) {
                $changed[$key] = $this->perLanguage("hata.panel.auth.{$config}", $changed[$key]);
            }
        }

        $rest = array_diff_key($changed, array_flip([...self::LOGO_FIELDS, 'auth_image']));

        if ($rest !== []) {
            app(UpdateSiteSettings::class)->handle($actor, $rest);
        }
    }

    private function persistAuthImage(HataUser $actor, ?int $mediaId): void
    {
        if ($mediaId === null) {
            app(SettingImage::class)->remove($actor, 'auth_image');

            return;
        }

        try {
            app(SettingImage::class)->set($actor, 'auth_image', $mediaId, AuthPage::IMAGE_EXTENSIONS, (string) __('hata::site_settings.auth.image'));
        } catch (ValidationException|AuthorizationException) {
            throw ValidationException::withMessages(['data.auth_image' => __('hata::media.picker.invalid')]);
        }
    }

    /**
     * The "logo file is missing" button: stops using the logo at once, without Save. The page's guard has checked
     * `settings.edit` for this request.
     */
    public function removeLogo(string $variant): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        if (! in_array($variant, SiteLogo::VARIANTS, true)) {
            return;
        }

        app(RemoveLogo::class)->handle($actor, $variant);

        Notification::make()->title(__('hata::site_settings.logo.removed'))->success()->send();

        $this->redirect($this->formUrl());
    }

    /**
     * The scheme as chosen in the form, as CSS that overrides the saved one: drawn with the page, and asked for by the
     * browser when a colour changes (renderless: the answer is the CSS, nothing is drawn again).
     */
    #[Renderless]
    public function previewCss(): string
    {
        return ColorScheme::resolve(
            $this->formText('color_scheme', ''),
            is_string($this->data['color_accent'] ?? null) ? $this->data['color_accent'] : '',
            $this->formText('color_gray', ''),
            (bool) ($this->data['color_tint_sidebar'] ?? false),
        )->css(includeStock: true);
    }

    /**
     * Whether the variant's setting holds a media id whose file is gone (row deleted, file missing or not a logo):
     * the picker shows no choice then, so the slot offers its own Remove.
     */
    public function logoIsMissing(string $variant): bool
    {
        return is_int(config("hata.panel.logo.{$variant}")) && SiteLogo::own($variant) === null;
    }

    /**
     * The file shown for each variant (no fallback to the other one): the one in the picker, so the preview follows it
     * before Save. A picked id that differs from the stored one is looked up in one query and only trusted when the
     * user may browse the library (as `SetLogo` requires); otherwise the stored logo shows.
     *
     * @return array<string, Media|null>
     */
    #[Computed]
    public function chosenLogos(): array
    {
        $logos = ['light' => SiteLogo::own('light'), 'dark' => SiteLogo::own('dark')];
        $user = Auth::user();

        if (! $user instanceof HataUser || ! $user->can('viewAny', Media::class)) {
            return $logos;
        }

        $picked = [];

        foreach (SiteLogo::VARIANTS as $variant) {
            $id = $this->data["logo_{$variant}"] ?? null;

            if (is_numeric($id) && (int) $id > 0 && (int) $id !== $logos[$variant]?->id) {
                $picked[$variant] = (int) $id;
            }
        }

        if ($picked === []) {
            return $logos;
        }

        $found = Media::query()->whereKey(array_values($picked))->get()->keyBy('id');
        $acceptance = new MediaAcceptance('image', SiteLogo::EXTENSIONS);

        foreach ($picked as $variant => $id) {
            $media = $found->get($id);

            if ($media instanceof Media && $acceptance->allows($media)) {
                $logos[$variant] = $media;
            }
        }

        return $logos;
    }

    /**
     * Three dots per scheme: the light accent, the light sidebar and the dark sidebar; "Custom" from the company colour
     * and gray in the form (as the form opened, or as last sent: drawn with the form, not live while typing).
     *
     * @return array<string, list<string>>
     */
    private function schemeSwatches(): array
    {
        $swatches = [];

        foreach ([...array_keys(ColorScheme::PRESETS), ColorScheme::CUSTOM] as $key) {
            $scheme = $key === ColorScheme::CUSTOM
                ? ColorScheme::resolve($key, $this->formText('color_accent', config('hata.panel.colors.accent')), $this->formText('color_gray', config('hata.panel.colors.gray')), true)
                : ColorScheme::resolve($key, null, null, true);
            $variables = $scheme->variables(includeStock: true);

            $swatches[$key] = [$variables['light']['--color-accent'], $variables['light']['--color-sidebar'], $variables['dark']['--color-sidebar']];
        }

        return $swatches;
    }

    private function logoField(string $variant): MediaFile
    {
        return MediaFile::make("logo_{$variant}")
            ->label("hata::site_settings.logo.{$variant}")
            ->accept('image')
            ->extensions(SiteLogo::EXTENSIONS);
    }

    /**
     * A text value of the form as the browser sent it; anything else (an array crafted in a request) counts as unset.
     */
    private function formText(string $key, mixed $default): string
    {
        $value = $this->data[$key] ?? $default;

        return is_string($value) ? $value : (is_string($default) ? $default : '');
    }
}
