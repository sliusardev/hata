<?php

namespace Hata\GlobalFields;

use Hata\Blocks\MenuResolver;
use Hata\Forms\Components\Contracts\Container;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Schema;
use Hata\Forms\StoredValue;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Models\Setting;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Content\FieldValues;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Media\MediaLookup;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Collection;

/**
 * The values of the global fields, for one request (bound `scoped`: resolve it per call). Each field is a row of its own in
 * the `settings` table (`field.<name>`), read from the rows `SiteSettings` already holds.
 *
 * Cost: no query; one for the files of all the fields together, when the first field that holds files is read.
 */
final class GlobalFieldValues
{
    public const string PREFIX = 'field.';

    /**
     * @var array<string, list<Field|Container>>
     */
    private array $components = [];

    /**
     * @var array<string, array<string, Field>>
     */
    private array $fields = [];

    private bool $built = false;

    /**
     * The values resolved so far, by name and language.
     *
     * @var array<string, mixed>
     */
    private array $values = [];

    private ?FieldValues $resolver = null;

    public function __construct(
        private readonly GlobalFields $registry,
        private readonly SiteSettings $settings,
    ) {}

    /**
     * A field ready to print, as a block's fields are (`FieldValues`): a file is its `Media`, rich text an `HtmlString`,
     * rows a list of arrays (empty rows and galleries `[]`, anything else empty null). A translatable field answers in the given content language (this request's by default),
     * else in the default one; without a stored value it is the field's `default()`. Null for a name no group declares.
     */
    public function get(string $name, ?string $locale = null): mixed
    {
        $field = $this->field($name);

        if ($field === null) {
            return null;
        }

        $locale ??= app(ContentLocales::class)->current()->code;
        $key = $name."\0".$locale;

        if (! array_key_exists($key, $this->values)) {
            $stored = $this->stored($field, $locale);
            $this->values[$key] = match (true) {
                // a list is always there to loop over; anything else empty is null, so `@if` and `??` work
                $stored === null => $field->holdsRows() || $field instanceof Gallery ? [] : null,
                $field->holdsMedia(), $field->holdsRows() => $this->resolver()->value($field, $stored),
                default => $stored,
            };
        }

        return $this->values[$key];
    }

    public function field(string $name): ?Field
    {
        return $this->fields()[$name] ?? null;
    }

    /**
     * Every global field by its name.
     *
     * @return array<string, Field>
     */
    public function fields(): array
    {
        $this->build();

        return array_merge(...array_values($this->fields));
    }

    /**
     * The group's fields that hold a value, by name.
     *
     * @return array<string, Field>
     */
    public function fieldsOf(GlobalFieldGroup $group): array
    {
        $this->build();

        return $this->fields[$group->key] ?? [];
    }

    /**
     * @return list<Field|Container>
     */
    public function componentsOf(GlobalFieldGroup $group): array
    {
        $this->build();

        return $this->components[$group->key] ?? [];
    }

    /**
     * Calls every group's closure once and defines a setting per field. A name two groups declare is a mistake: the
     * first one's field stays, the other's is left out.
     */
    private function build(): void
    {
        if ($this->built) {
            return;
        }

        $this->built = true;
        $owners = [];

        foreach ($this->registry->all() as $group) {
            $this->fields[$group->key] = [];
            $this->components[$group->key] = [];
            $keep = function (Field $field) use (&$owners, $group): bool {
                if (! $field->holdsValue()) {
                    return true;
                }

                if (isset($owners[$field->name])) {
                    $this->registry->taken($field->name, $group->key, $owners[$field->name]);

                    return false;
                }

                $owners[$field->name] = $group->key;

                return true;
            };
            $check = function (Field $field) use ($group): void {
                if ($field->holdsValue()) {
                    $this->fields[$group->key][$field->name] = $field;
                    $this->settings->define(self::PREFIX.$field->name, encrypted: $field instanceof TextInput && $field->isPassword);
                }
            };

            foreach (($group->components)() as $component) {
                $kept = Schema::narrow($component, $keep, $check);

                if ($kept !== null) {
                    $this->components[$group->key][] = $kept;
                }
            }
        }
    }

    /**
     * Records which files a field's row uses, in every language.
     */
    public static function recordUsages(Setting $setting, Field $field, mixed $stored): void
    {
        $ids = [];

        foreach ($field->isTranslatable ? (is_array($stored) ? $stored : []) : [$stored] as $value) {
            $ids = [...$ids, ...$field->mediaIds($value)];
        }

        MediaUsage::sync($setting, $setting->key, $ids);
    }

    /**
     * Whether a usage belongs to a global field's row.
     */
    public static function isUsage(Setting $setting, string $usage): bool
    {
        return $usage === $setting->key && str_starts_with($usage, self::PREFIX);
    }

    /**
     * What the media library calls the use: "Global field: <label>", the name alone once the field left the code.
     */
    public function usageLabel(string $usage): string
    {
        $name = substr($usage, strlen(self::PREFIX));

        return (string) __('hata::site_settings.global_fields.usage', ['label' => $this->field($name)?->labelText() ?? $name]);
    }

    /**
     * Takes a file that is being deleted out of the field's row, inside the delete's transaction.
     */
    public function forgetMedia(Setting $setting, int $mediaId): void
    {
        $value = StoredValue::withoutMedia($this->field(substr($setting->key, strlen(self::PREFIX))), $setting->value, $mediaId);

        if (StoredValue::filled($value)) {
            $setting->forceFill(['value' => $value])->save();
        } else {
            $setting->delete();
        }

        $this->settings->forgetStored();
    }

    private function stored(Field $field, string $locale): mixed
    {
        $value = StoredValue::fitted($field, $this->settings->value(self::PREFIX.$field->name));

        if ($field->isTranslatable && is_array($value)) {
            $value = StoredValue::filled($value[$locale] ?? null) ? $value[$locale] : ($value[app(ContentLocales::class)->defaultCode()] ?? null);
        }

        if ($value !== null || ! $field->hasDefault()) {
            return $value;
        }

        $default = $field->getDefaultState();

        return $default !== null && StoredValue::fits($field, $default) ? StoredValue::safe($field, $default) : null;
    }

    private function resolver(): FieldValues
    {
        return $this->resolver ??= new FieldValues($this->files(), app()->makeWith(MenuResolver::class, ['locale' => app(ContentLocales::class)->current()->code]), app(BodyRenderer::class));
    }

    /**
     * The files of every field in every language: a page usually prints several (the logos, a map), so they are read
     * together.
     *
     * @return Collection<int, Media>
     */
    private function files(): Collection
    {
        $ids = [];

        foreach ($this->fields() as $field) {
            if (! $field->holdsMedia()) {
                continue;
            }

            $stored = StoredValue::fitted($field, $this->settings->value(self::PREFIX.$field->name));

            foreach ($field->isTranslatable ? (is_array($stored) ? $stored : []) : [$stored] as $value) {
                $ids = [...$ids, ...$field->mediaIds($value)];
            }
        }

        return new Collection(app(MediaLookup::class)->many(array_values(array_unique($ids))));
    }
}
