<?php

namespace Hata\Themes;

use Flux\Flux;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Models\MediaUsage;
use Hata\Models\Setting;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A theme's own settings: one row of the `settings` table per theme (`theme.<key>`), its value a JSON object of the
 * declared fields' stored values (a translatable field's value is `locale => value`). Read from the rows
 * `SiteSettings::stored()` already holds, so reading costs no query; never a defined site setting, never applied to
 * config, never moving the sitemap's marker. Only declared fields count: a stored value whose field left the manifest
 * is ignored, and dropped on the next put(). A theme's row is read and written only for that theme, so the row of an
 * inactive or deleted theme is kept and inert; its file usages still work in the library.
 */
final readonly class ThemeSettings
{
    public const string PREFIX = 'theme.';

    /**
     * The most a theme's row may take as JSON: the `settings.value` column is a MySQL `text`, 64 KB.
     */
    public const int MAX_BYTES = 60000;

    public function __construct(
        private SiteSettings $settings,
        private ThemeRepository $repository,
    ) {}

    /**
     * The stored values of the declared fields only.
     *
     * @return array<string, mixed>
     */
    public function all(ThemeManifest $theme): array
    {
        return $this->declared($theme, $this->row($theme->key));
    }

    /**
     * One declared field's stored value, else the field's `default()` (so a theme renders with its author's values
     * before anyone saves its settings), else null; null as well when the field is not declared. A translatable field
     * answers the given language's value (by default the current content language), else the default language's, else
     * the field's default. No query: the row comes from the settings already loaded.
     */
    public function get(ThemeManifest $theme, string $name, ?string $locale = null): mixed
    {
        $field = $theme->setting($name);

        if ($field === null) {
            return null;
        }

        $value = $this->fitted($field, $this->row($theme->key)[$name] ?? null);

        if ($value !== null && $field->isTranslatable) {
            /** @var array<string, mixed> $value */
            $locales = app(ContentLocales::class);
            $locale ??= $locales->current()->code;
            $value = $this->filled($value[$locale] ?? null) ? $value[$locale] : ($value[$locales->defaultCode()] ?? null);
        }

        return $value ?? $this->defaultOf($field);
    }

    /**
     * The field's default as it may be stored (a value of the wrong shape counts as none), or null.
     */
    private function defaultOf(Field $field): mixed
    {
        if (! $field->hasDefault()) {
            return null;
        }

        $value = $field->getDefaultState();

        return $value !== null && $this->fits($field, $value) ? $this->safe($field, $value) : null;
    }

    /**
     * Store the form values of a theme's declared fields (keyed by name; a translatable field's value keyed by
     * language code): each through the field's toStorage(), undeclared names and unknown languages dropped, a null
     * value removed. Fields not given keep their stored value (a module's own save may give only some); values whose field left the manifest are dropped. One
     * row and its file usages, in one transaction; the settings cache is read again after it commits.
     *
     * @param  array<string, mixed>  $values
     */
    public function put(ThemeManifest $theme, array $values): void
    {
        DB::transaction(function () use ($theme, $values): void {
            // the row as it is now, locked, not the settings cache: a save on another server is never overwritten
            Setting::query()->createOrFirst(['key' => self::PREFIX.$theme->key], ['value' => []]);
            $setting = Setting::query()->where('key', self::PREFIX.$theme->key)->lockForUpdate()->firstOrFail();

            $row = $this->merge($theme, $this->declared($theme, is_array($setting->value) ? $setting->value : []), $values);

            if (strlen(json_encode($row, JSON_THROW_ON_ERROR)) > self::MAX_BYTES) {
                throw ValidationException::withMessages(['values' => __('hata::themes.settings.too_large')]);
            }

            $setting->forceFill(['value' => $row])->save();
            $mediaFields = [];

            foreach ($theme->settings as $field) {
                if (! $field->holdsMedia()) {
                    continue;
                }

                $usage = $this->usageField($theme->key, $field->name);
                $mediaFields[] = $usage;
                $stored = $row[$field->name] ?? null;
                $ids = [];

                foreach ($field->isTranslatable ? (is_array($stored) ? $stored : []) : [$stored] as $value) {
                    $ids = [...$ids, ...$field->mediaIds($value)];
                }

                MediaUsage::sync($setting, $usage, $ids);
            }

            // usages of fields that left the manifest
            MediaUsage::query()
                ->where('usable_type', $setting->getMorphClass())
                ->where('usable_id', $setting->getKey())
                ->whereNotIn('field', $mediaFields)
                ->delete();
        });

        $this->settings->forgetStored();
    }

    /**
     * The row with the given form values put over it.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function merge(ThemeManifest $theme, array $row, array $values): array
    {
        $codes = app(ContentLocales::class)->codes();

        foreach ($theme->settings as $field) {
            if (! array_key_exists($field->name, $values)) {
                continue;
            }

            $given = $values[$field->name];

            if ($field->isTranslatable) {
                $current = is_array($row[$field->name] ?? null) ? $row[$field->name] : [];

                foreach (is_array($given) ? $given : [] as $locale => $value) {
                    // a numeric array key comes back as an int
                    $locale = (string) $locale;

                    if (! in_array($locale, $codes, true)) {
                        continue;
                    }

                    $stored = $field->toStorage($value);

                    if ($stored === null) {
                        unset($current[$locale]);
                    } else {
                        $current[$locale] = $stored;
                    }
                }

                $given = $current === [] ? null : $current;
            } else {
                $given = $field->toStorage($given);
            }

            if ($given === null) {
                unset($row[$field->name]);
            } else {
                $row[$field->name] = $given;
            }
        }

        return $row;
    }

    /**
     * The values of a stored row whose field is declared and whose shape still fits it.
     *
     * @param  array<array-key, mixed>  $stored
     * @return array<string, mixed>
     */
    private function declared(ThemeManifest $theme, array $stored): array
    {
        $values = [];

        foreach ($theme->settings as $field) {
            $value = $this->fitted($field, $stored[$field->name] ?? null);

            if ($value !== null) {
                $values[$field->name] = $value;
            }
        }

        return $values;
    }

    /**
     * A stored value as its field may hold it, or null when its shape no longer fits (a theme update changed the
     * field's kind or made it translatable or plain): such a value counts as not stored, so a template never receives
     * an array where it prints text, and the next put() drops it. A translatable field holds a map `code => value`
     * (a plain value stored before counts as not stored), keeping only the languages whose value fits.
     */
    private function fitted(Field $field, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (! $field->isTranslatable) {
            return $this->fits($field, $value) ? $this->safe($field, $value) : null;
        }

        if (! is_array($value) || array_is_list($value)) {
            return null;
        }

        $kept = [];

        foreach ($value as $code => $one) {
            $one = is_string($code) && $this->fits($field, $one) ? $this->safe($field, $one) : null;

            if ($one !== null) {
                $kept[$code] = $one;
            }
        }

        return $kept === [] ? null : $kept;
    }

    /**
     * A rich text value through the body sanitizer again, as it is printed unescaped: text stored while the field was
     * another kind (a theme update turned a TextInput into a RichEditor) must never reach the page raw. Stored rich text is
     * already clean, so it comes back as it was (less the markup of a button the field has since lost); the cost is one
     * sanitizer pass per rich text value read.
     */
    private function safe(Field $field, mixed $value): mixed
    {
        return $field instanceof RichEditor && is_string($value) ? app(BodySanitizer::class)->clean($value, $field->allowedButtons()) : $value;
    }

    /**
     * Whether one plain value has the shape the field stores: a list of ids for a gallery, an id for a file, a number,
     * a yes/no, a `#rrggbb` colour, text for the text kinds, and anything but an array for a field class Hata does not know.
     */
    private function fits(Field $field, mixed $value): bool
    {
        return match (true) {
            $field instanceof Gallery => is_array($value) && array_is_list($value) && array_filter($value, fn (mixed $id): bool => ! is_int($id)) === [],
            $field instanceof MediaFile => is_int($value),
            $field instanceof TextInput && $field->isNumeric => is_int($value) || is_float($value),
            $field instanceof Toggle => is_bool($value),
            $field instanceof ColorPicker => is_string($value) && preg_match(ColorPicker::PATTERN, $value) === 1,
            $field instanceof TextInput, $field instanceof Textarea, $field instanceof RichEditor, $field instanceof DatePicker,
            $field instanceof Select => is_string($value),
            default => ! is_array($value),
        };
    }

    /**
     * The settings form of a theme (the shared form core, place `ThemeSettings`): its fields as the manifest lists
     * them, or one vertical `Tabs` with a `Tab` per manifest tab (the tab's id its manifest key, so `?tab=<key>` opens it; its
     * label read from the theme's texts; its icon only when Flux has it, so a misspelt icon never breaks the page).
     * Labels and option labels are the theme's: a `theme::` line from its lang files (read as data, the theme is
     * never put in use), another key through the translator, else the content field label when one exists, else the
     * field's name in words. Code only, with the theme's lang files read once each.
     */
    public function form(ThemeManifest $theme): Form
    {
        $texts = new ThemeTexts;
        $text = fn (string $line): string => (string) $texts->text($theme, $line);

        if ($theme->settingTabs === []) {
            $components = $theme->settings;
        } else {
            $tabs = [];

            foreach ($theme->settingTabs as $key => $tab) {
                $icon = $tab['icon'] !== null && Flux::componentExists('icon.'.$tab['icon']) ? $tab['icon'] : null;
                $tabs[] = Tab::make($text($tab['label']))->id((string) $key)->icon($icon)->schema($theme->settingsOf((string) $key));
            }

            $components = [Tabs::make()->tabs($tabs)->vertical()->persistTabInQueryString('tab')];
        }

        return Form::make($components, FormPlace::ThemeSettings, "the theme [{$theme->key}]")
            ->labelsUsing(function (Field $field) use ($text): string {
                if ($field->labelKey !== null) {
                    return str_starts_with($field->labelKey, 'theme::') ? $text($field->labelKey) : $field->labelText();
                }

                if (Lang::has("hata_content.fields.{$field->name}") || Lang::has("hata::content.fields.{$field->name}")) {
                    return $field->labelText();
                }

                return Str::ucfirst(str_replace(['_', '-'], ' ', $field->name));
            })
            ->optionLabelsUsing(fn (string $label): string => str_starts_with($label, 'theme::') ? $text($label) : VendorTranslations::label($label));
    }

    /**
     * What the media library calls a file usage of a theme setting (`theme.<key>.<name>`): "Theme setting: <field
     * label>", or the raw `<key>.<name>` when the theme, the field or its label is gone.
     */
    public function usageLabel(Setting $setting, string $usage): string
    {
        [$key, $name] = $this->parse($setting, $usage);
        $theme = $key === null ? null : $this->repository->find($key);
        $field = $theme?->setting($name);

        return __('hata::themes.settings.usage', ['label' => $theme === null || $field === null ? $this->rawName($key, $name, $usage) : $this->label($theme, $field, "{$key}.{$name}")]);
    }

    /**
     * Where a viewer who may manage themes edits the setting; null when the theme is gone or the page does not exist.
     */
    public function usageUrl(Setting $setting, string $usage, ?HataUser $viewer): ?string
    {
        [$key] = $this->parse($setting, $usage);

        if ($key === null || ! Route::has('admin.pages.themes.settings') || ! $viewer?->can('themes.manage') || $this->repository->find($key) === null) {
            return null;
        }

        return route('admin.pages.themes.settings', ['key' => $key]);
    }

    /**
     * Empty a theme setting whose file is being deleted. Runs inside the delete's transaction; the settings cache is
     * read again after it commits. Works for a theme that is inactive, broken or deleted: without its field, the id is
     * taken out of the stored value as it is.
     */
    public function forgetMedia(Setting $setting, string $usage, int $mediaId): void
    {
        [$key, $name] = $this->parse($setting, $usage);

        if ($key === null) {
            return;
        }

        $row = is_array($setting->value) ? $setting->value : [];

        if (! array_key_exists($name, $row)) {
            return;
        }

        $field = $this->repository->find($key)?->setting($name);
        $value = $row[$name];

        if ($field !== null && $field->holdsMedia() && (! $field->isTranslatable || is_array($value))) {
            $value = $field->isTranslatable
                ? array_filter(array_map(fn (mixed $one): mixed => $field->withoutMedia($one, $mediaId), $value), $this->filled(...))
                : $field->withoutMedia($value, $mediaId);
        } else {
            $value = $this->withoutId($value, $mediaId);
        }

        if ($value === null || $value === []) {
            unset($row[$name]);
        } else {
            $row[$name] = $value;
        }

        $setting->forceFill(['value' => $row])->save();
        $this->settings->forgetStored();
    }

    /**
     * Whether a usage field belongs to a theme's row: the row is `theme.<key>` and the field `theme.<key>.<name>`.
     */
    public static function isUsage(Setting $setting, string $usage): bool
    {
        return str_starts_with($setting->key, self::PREFIX) && str_starts_with($usage, $setting->key.'.') && strlen($usage) > strlen($setting->key) + 1;
    }

    private function usageField(string $key, string $name): string
    {
        return self::PREFIX.$key.'.'.$name;
    }

    /**
     * @return array{0: string|null, 1: string} the theme key (null when it is not a key) and the field name
     */
    private function parse(Setting $setting, string $usage): array
    {
        if (! self::isUsage($setting, $usage)) {
            return [null, $usage];
        }

        $key = substr($setting->key, strlen(self::PREFIX));
        $name = substr($usage, strlen($setting->key) + 1);

        return [$this->repository->isKey($key) ? $key : null, $name];
    }

    private function rawName(?string $key, string $name, string $usage): string
    {
        return $key === null ? $usage : "{$key}.{$name}";
    }

    /**
     * The field's label: a `theme::` label read from the theme's lang files as data (its translations are loaded only
     * while it is in use, and the library never puts it in use), else the label as written; the raw name when the
     * `theme::` line is missing, or when the field names no label and no content translation has one.
     */
    private function label(ThemeManifest $theme, Field $field, string $raw): string
    {
        if ($field->labelKey !== null && str_starts_with($field->labelKey, 'theme::')) {
            $text = (new ThemeTexts)->text($theme, $field->labelKey);

            return $text === null || $text === $field->labelKey ? $raw : $text;
        }

        if ($field->labelKey !== null) {
            return $field->labelText();
        }

        return Lang::has("hata_content.fields.{$field->name}") || Lang::has("hata::content.fields.{$field->name}") ? $field->labelText() : $raw;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $key): array
    {
        $row = $this->settings->stored()[self::PREFIX.$key] ?? null;

        return is_array($row) ? $row : [];
    }

    private function filled(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== [];
    }

    /**
     * The stored value without that id, for a field that is no longer declared: a number equal to it becomes null and
     * is taken out of a list or a map.
     */
    private function withoutId(mixed $value, int $mediaId): mixed
    {
        if (! is_array($value)) {
            return is_numeric($value) && (int) $value === $mediaId ? null : $value;
        }

        $kept = [];

        foreach ($value as $index => $one) {
            $one = $this->withoutId($one, $mediaId);

            if ($this->filled($one)) {
                $kept[$index] = $one;
            }
        }

        return array_is_list($value) ? array_values($kept) : $kept;
    }
}
