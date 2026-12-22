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

    public function isAvailable(): bool
    {
        return Hata::globalFields()->inspect()['entries'] !== [];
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
     * Each changed field into its own setting: a text of a language that is off is kept, and the files used are recorded.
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

            $key = $this->settingKey($field);
            $row = $field->isTranslatable || $field->holdsMedia() ? Setting::query()->where('key', $key)->lockForUpdate()->first() : null;

            if ($field->isTranslatable) {
                $value = array_filter([...(is_array($row?->value) ? $row->value : []), ...(is_array($value) ? $value : [])], StoredValue::filled(...)) ?: null;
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

        app()->forgetInstance(GlobalFieldValues::class);
    }
}
