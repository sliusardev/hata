<?php

namespace Hata\Livewire\Admin\Settings;

use Hata\Actions\Settings\UpdateSiteSettings;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Field;
use Hata\Forms\StoredValue;
use Hata\GlobalFields\GlobalFieldValues;
use Hata\Hata;
use Hata\Livewire\Admin\Settings\Concerns\KeepsTextsPerLanguage;
use Hata\Models\Setting;
use Hata\Pages\SettingsPage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The Global fields tab of Site settings (`/admin/settings/global-fields`, `admin.pages.global-fields-settings`): the fields
 * the site and its modules declare with `Hata::globalFields()`, group after group; without any it is no tab and answers
 * 404. A field is stored as the setting `field.<name>` (`GlobalFieldValues`).
 */
final class GlobalFieldsSettingsPage extends SettingsPage
{
    use KeepsTextsPerLanguage;

    public function title(): string
    {
        return (string) __('hata::site_settings.global_fields.heading');
    }

    public function navigationIcon(): string
    {
        return 'globe-alt';
    }

    public function navigationSort(): int
    {
        return 15;
    }

    /**
     * Whether there is a group the signed-in user may edit.
     */
    public function isAvailable(): bool
    {
        $user = Auth::user();

        return ($user instanceof HataUser ? Hata::globalFields()->entriesFor($user) : Hata::globalFields()->inspect()['entries']) !== [];
    }

    public function mount(): void
    {
        abort_unless($this->isAvailable(), 404);

        parent::mount();
    }

    /**
     * The groups the user may edit.
     */
    public function form(): array
    {
        $user = Auth::user();
        $values = app(GlobalFieldValues::class);
        // defines every field's setting
        $values->fields();
        $components = [];

        foreach ($user instanceof HataUser ? Hata::globalFields()->entriesFor($user) : [] as $group) {
            $components = [...$components, ...$values->componentsOf($group)];
        }

        return $components;
    }

    protected function settingKey(Field $field): string
    {
        return GlobalFieldValues::PREFIX.$field->name;
    }

    /**
     * Only what is stored, so that a field nobody saved opens with its `default()`.
     */
    protected function valuesInEffect(): array
    {
        return array_filter(parent::valuesInEffect(), fn (mixed $value): bool => $value !== null);
    }

    /**
     * Each changed field into its own setting, and the files it uses recorded. Of a translatable field only the languages
     * changed here are written: a language that is off, or that another administrator saved meanwhile, keeps its value.
     */
    protected function persist(array $changed): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        $settings = [];
        $withFiles = [];

        foreach ($changed as $name => $value) {
            $field = $this->form->field($name);

            if ($field === null) {
                continue;
            }

            $given = $value;
            $key = $this->settingKey($field);
            $row = $field->isTranslatable || $field->holdsMedia() ? Setting::query()->where('key', $key)->lockForUpdate()->first() : null;

            if ($field->isTranslatable) {
                $value = array_filter([...(is_array($row?->value) ? $row->value : []), ...$this->changedLanguages($name, is_array($value) ? $value : [], $row !== null)], StoredValue::filled(...)) ?: null;
            }

            if (! GlobalFieldValues::fits($field, $value)) {
                throw ValidationException::withMessages([$this->errorKey($name, $given) => __('hata::site_settings.global_fields.too_large')]);
            }

            if ($field->holdsMedia()) {
                $withFiles[$key] = [$field, $value];

                if ($value === null && $row !== null) {
                    // before its row goes
                    GlobalFieldValues::recordUsages($row, $field, null);
                }
            }

            $settings[$key] = $value;
        }

        app(UpdateSiteSettings::class)->handle($actor, $settings);

        foreach (Setting::query()->whereIn('key', array_keys($withFiles))->get() as $row) {
            GlobalFieldValues::recordUsages($row, ...$withFiles[$row->key]);
        }
    }

    /**
     * The languages whose value differs from the one the form opened with; all of them for the field's first save.
     *
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function changedLanguages(string $name, array $value, bool $isStored): array
    {
        $loaded = $this->loaded[$name] ?? null;

        return $isStored && is_array($loaded)
            ? array_filter($value, fn (mixed $one, string $code): bool => $one !== ($loaded[$code] ?? null), ARRAY_FILTER_USE_BOTH)
            : $value;
    }

    /**
     * Where an error of a field is drawn: a translatable field shows it in a language, here the one with the longest value.
     */
    private function errorKey(string $name, mixed $given): string
    {
        if ($this->form->field($name)?->isTranslatable !== true || ! is_array($given) || $given === []) {
            return "data.{$name}";
        }

        $lengths = array_map(fn (mixed $one): int => strlen((string) json_encode($one)), $given);
        arsort($lengths);

        return "data.{$name}.".array_key_first($lengths);
    }
}
