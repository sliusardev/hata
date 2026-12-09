<?php

namespace Hata\Livewire\Admin;

use Flux\Flux;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\RichEditor;
use Hata\Models\Media;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\Language;
use Hata\Support\Translation\VendorTranslations;
use Hata\Themes\ThemeManifest;
use Hata\Themes\ThemeRepository;
use Hata\Themes\Themes;
use Hata\Themes\ThemeSettings;
use Hata\Themes\ThemeTexts;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A theme's settings page (`/admin/themes/{key}`): the form of the fields its manifest declares, drawn with the entry
 * form's field views and saved through ThemeSettings. A manifest with tabs gets the Site settings layout: the open tab
 * is `?tab=` (an unknown one opens the first), only its fields are loaded, and Save validates and stores only them,
 * merged into the stored row so the other tabs keep their values; switching tabs is navigation, under the page's
 * unsaved-changes guard. Works for an inactive theme, so its settings can be
 * prepared before it goes live. Reads the manifest only: the theme is never put in use here, and its `theme::` labels
 * are read from its lang files as data (ThemeTexts). A class rather than logic in the SFC: PHPStan doesn't analyse SFC
 * files (decision 32).
 *
 * @property-read ThemeManifest $theme
 * @property-read array<int, string> $editorImages
 */
abstract class ThemeSettingsPage extends Component
{
    #[Locked]
    public string $key = '';

    /**
     * The open tab's key; empty for a manifest without tabs. Set from `?tab=` on mount, never by a later request.
     */
    #[Url]
    #[Locked]
    public string $tab = '';

    /**
     * The form of the open tab: a field's value by name; a translatable field's by name and language code.
     *
     * @var array<string, mixed>
     */
    public array $values = [];

    /**
     * The form as it was loaded or last saved, for the browser's unsaved-changes check.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $saved = [];

    private ?ThemeTexts $texts = null;

    public function mount(string $key): void
    {
        $this->authorizeThemes();
        $this->key = $key;

        $theme = $this->theme;
        $this->tab = $theme->settingTabs === [] ? '' : (array_key_exists($this->tab, $theme->settingTabs) ? $this->tab : (string) array_key_first($theme->settingTabs));
        $stored = app(ThemeSettings::class)->all($theme);
        $codes = app(ContentLocales::class)->codes();

        $default = app(ContentLocales::class)->defaultCode();

        // A field with nothing stored shows its default (a translatable one in the default language, which the others
        // fall back to), as the public side answers it.
        foreach ($this->openFields() as $field) {
            $value = $stored[$field->name] ?? null;
            $isStored = array_key_exists($field->name, $stored);

            if ($field->isTranslatable) {
                $this->values[$field->name] = [];

                foreach ($codes as $code) {
                    $this->values[$field->name][$code] = $field->formValueOf(is_array($value) ? ($value[$code] ?? null) : null, $isStored || $code !== $default);
                }
            } else {
                $this->values[$field->name] = $field->formValueOf($value, $isStored);
            }
        }

        $this->saved = $this->values;
    }

    /**
     * Validate the open tab's fields with ThemeSettings::rules() and store only them, merged into the theme's row;
     * the page stays open. A value of another tab's field sent with the request is ignored.
     */
    public function save(): void
    {
        $this->authorizeThemes();
        $theme = $this->theme;
        $settings = app(ThemeSettings::class);
        $names = array_map(fn (Field $field): string => $field->name, $this->openFields());

        $validated = $this->validate($settings->rules($theme, $names), [], $this->attributeNames());
        $values = $validated['values'] ?? [];

        $settings->put($theme, array_intersect_key(is_array($values) ? $values : [], array_flip($names)));
        $this->saved = $this->values;

        Flux::toast(variant: 'success', text: __('hata::themes.settings_page.saved'));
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

    /**
     * The fields of the open tab (every field for a manifest without tabs).
     *
     * @return list<Field>
     */
    protected function openFields(): array
    {
        return $this->theme->settingsOf($this->tab === '' ? null : $this->tab);
    }

    /**
     * The tabs for the tab bar, in order, labels read as the theme's texts and an icon only when Flux has it (a
     * misspelt icon must not break the page); empty for a manifest without tabs.
     *
     * @return list<array{key: string, label: string, icon: string|null}>
     */
    protected function tabs(): array
    {
        $tabs = [];

        foreach ($this->theme->settingTabs as $key => $tab) {
            $tabs[] = [
                'key' => (string) $key,
                'label' => (string) $this->text($tab['label']),
                'icon' => $tab['icon'] !== null && Flux::componentExists('icon.'.$tab['icon']) ? $tab['icon'] : null,
            ];
        }

        return $tabs;
    }

    /**
     * The theme's name as its card shows it.
     */
    protected function themeName(): string
    {
        return $this->text($this->theme->name) ?? $this->key;
    }

    protected function isActive(): bool
    {
        return app(Themes::class)->activeKey() === $this->key;
    }

    /**
     * A field's label: a `theme::` key from the theme's lang files, another key through the translator, else the
     * content field label when one exists, else the field's name in words.
     */
    protected function fieldLabel(Field $field): string
    {
        if ($field->labelKey !== null) {
            return str_starts_with($field->labelKey, 'theme::') ? (string) $this->text($field->labelKey) : $field->labelText();
        }

        if (Lang::has("hata_content.fields.{$field->name}") || Lang::has("hata::content.fields.{$field->name}")) {
            return $field->labelText();
        }

        return Str::ucfirst(str_replace(['_', '-'], ' ', $field->name));
    }

    /**
     * A select option's label: a `theme::` key from the theme's lang files, another through the translator.
     */
    protected function optionLabel(string $label): string
    {
        return str_starts_with($label, 'theme::') ? (string) $this->text($label) : VendorTranslations::label($label);
    }

    /**
     * Every language of the site, in its order: a translatable field has an input for each.
     *
     * @return list<Language>
     */
    protected function languages(): array
    {
        return app(ContentLocales::class)->all();
    }

    /**
     * Current URLs of the images in the rich text fields (id => url), so the editors can show them. One query when
     * there is any image, none otherwise.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function editorImages(): array
    {
        $sanitizer = app(BodySanitizer::class);
        $ids = [];

        foreach ($this->openFields() as $field) {
            if (! $field instanceof RichEditor) {
                continue;
            }

            $value = $this->values[$field->name] ?? null;

            foreach ($field->isTranslatable && is_array($value) ? $value : [$value] as $html) {
                if (is_string($html)) {
                    $ids = [...$ids, ...$sanitizer->mediaIds($html)];
                }
            }
        }

        if ($ids === []) {
            return [];
        }

        return Media::query()->whereIn('id', array_unique($ids))->get()
            ->filter(fn (Media $media): bool => $media->isImage())
            ->mapWithKeys(fn (Media $media): array => [$media->id => $media->url()])
            ->all();
    }

    protected function hasRichText(): bool
    {
        foreach ($this->openFields() as $field) {
            if ($field instanceof RichEditor) {
                return true;
            }
        }

        return false;
    }

    protected function authorizeThemes(): void
    {
        Gate::authorize('themes.manage');
    }

    /**
     * The labels validation messages name the fields by.
     *
     * @return array<string, string>
     */
    private function attributeNames(): array
    {
        $names = [];

        foreach ($this->openFields() as $field) {
            if ($field->isTranslatable) {
                foreach ($this->languages() as $language) {
                    $names["values.{$field->name}.{$language->code}"] = $this->languageLabel($field, $language);
                }
            } else {
                $names["values.{$field->name}"] = $this->fieldLabel($field);
            }
        }

        return $names;
    }

    /**
     * A translatable field's label for one language.
     */
    protected function languageLabel(Field $field, Language $language): string
    {
        return __('hata::themes.settings_page.in_language', ['label' => $this->fieldLabel($field), 'language' => $language->native]);
    }

    private function text(?string $text): ?string
    {
        return ($this->texts ??= new ThemeTexts)->text($this->theme, $text);
    }
}
