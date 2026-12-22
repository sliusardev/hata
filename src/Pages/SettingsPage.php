<?php

namespace Hata\Pages;

use Hata\Forms\Components\Contracts\Container;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\Schema;
use Hata\Notifications\Notification;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use LogicException;

/**
 * A page of the Site settings cluster whose form edits site settings (Filament's name, from its spatie-settings
 * plugin): each value field is named by a site setting key (`SiteSettings::define()`), and Save stores the keys the
 * admin changed.
 *
 * - The form opens with the values **in effect**: for a key over a config path that config (the stored settings are
 *   applied over it), for a stored-only key `SiteSettings::value()`, through `mutateFormDataBeforeFill()`. What the
 *   form started with, in the stored shape, is kept in the locked `$loaded`.
 * - Save validates (`getState()`, the fields' own casts), runs `mutateFormDataBeforeSave()`, and stores **only the keys
 *   whose value differs from `$loaded`** plus every typed secret (`changedData()`), so a value that comes from `.env`
 *   or a config default and was left alone is never frozen into the database (decision 36); a blank becomes null,
 *   which removes the row so the config value takes over again. `beforeSave()` may stop it (a confirmation dialog);
 *   `persist()` stores it (`SiteSettings::put()` by default; Hata's pages call their actions) inside one transaction.
 *   Then a success toast and a full reload of the page itself, so the layout shows a new site name or colours.
 * - A secret is a `TextInput::password()` field: never filled, written only when typed. An encrypted key on any other
 *   field is refused when the form is built, so a secret never reaches the browser by mistake. A field whose name is
 *   not a defined key is a mistake: a `LogicException` in `local` and `testing`, elsewhere the field is left out of the
 *   form and a warning is logged once per process.
 *
 * The permission is `settings.edit`, the cluster `SettingsCluster`, the slug the key without its `-settings` suffix
 * (`ShopSettingsPage` → key `shop-settings`, served at `<admin>/settings/shop`, named `admin.pages.shop-settings`).
 * Cost: the form is built on the page's own requests only; filling it reads config and the settings already cached
 * for the request, no query of its own.
 */
abstract class SettingsPage extends Page
{
    /**
     * The values the form started with, in the shape `getState()` gives them (secrets left out): what Save compares
     * with. Locked, so the browser cannot make a change look untouched.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $loaded = [];

    /**
     * Set while "Save and go" saves, so the save does not reload the page the user is leaving.
     */
    private bool $going = false;

    /**
     * The definition mistakes this process has logged already.
     *
     * @var array<string, true>
     */
    private static array $warned = [];

    public function cluster(): ?string
    {
        return SettingsCluster::class;
    }

    public function permission(): ?string
    {
        return 'settings.edit';
    }

    /**
     * The key without its `-settings` suffix: `shop-settings` → `shop`.
     */
    public function slug(): string
    {
        return Str::replaceEnd('-settings', '', $this->key());
    }

    public function navigationIcon(): string
    {
        return 'cog-6-tooth';
    }

    public function navigationGroup(): string
    {
        return 'administration';
    }

    protected function naturalContentWidth(): string
    {
        return '3xl';
    }

    public function mount(): void
    {
        $this->form->fill($this->mutateFormDataBeforeFill($this->valuesInEffect()));
        $this->loaded = $this->form->dehydrate($this->data);
    }

    /**
     * Validates the form and stores the changed settings (see the class), then reloads the page with a toast.
     */
    public function save(): void
    {
        $data = $this->mutateFormDataBeforeSave($this->form->getState());
        $changed = $this->changedData($data);

        if (! $this->beforeSave($changed)) {
            return;
        }

        if ($changed !== []) {
            DB::transaction(fn () => $this->persist($changed));
        }

        // The secrets go back to empty and the form is clean, so the leave-page warning stays quiet.
        foreach ($this->secretFields() as $field) {
            $this->data[$field->name] = '';
        }

        $this->loaded = $this->form->dehydrate($this->data);
        $this->finished = true;

        Notification::make()->title(__('hata::site_settings.messages.saved'))->success()->send();

        if (! $this->going) {
            // A full reload, so the layout picks up what changed (the site name, the colours).
            $this->redirect($this->reloadUrl());
        }
    }

    /**
     * "Save and go" (the leave dialog): saves without the reload, then lets the browser go on.
     */
    public function saveAndGo(string $url): void
    {
        $this->going = true;

        try {
            parent::saveAndGo($url);
        } finally {
            $this->going = false;
        }
    }

    /**
     * The page's address as the browser has it, its query kept (the open tab of `persistTabInQueryString()`).
     */
    private function reloadUrl(): string
    {
        $url = $this->formUrl();
        [$address, $query] = [...explode('?', (string) request()->headers->get('referer'), 2), ''];

        return $address === $url && $query !== '' ? $url.'?'.$query : $url;
    }

    /**
     * The setting a field is stored in: the one it is named by.
     */
    protected function settingKey(Field $field): string
    {
        return $field->name;
    }

    /**
     * The values the form opens with, by key (Filament's name): `$data` holds the values in effect; a page changes
     * their shape for its fields (an id as the option's string, a text per language).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $data;
    }

    /**
     * The validated values before the changed ones are picked (Filament's name): `$data` is `getState()`'s.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $data;
    }

    /**
     * What Save stores: the keys of `$data` whose value differs from `$loaded` (compared as text, arrays as JSON) and
     * every typed secret, a blank value as null. A page that stores some keys together overrides it and adds them.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function changedData(array $data): array
    {
        $secrets = array_map(fn (Field $field): string => $field->name, $this->secretFields());
        $changed = [];

        foreach ($data as $key => $value) {
            // a secret reaches `$data` only when something was typed (`password()` writes it only then)
            if (in_array($key, $secrets, true) || self::normalize($value) !== self::normalize($this->loaded[$key] ?? null)) {
                $changed[$key] = is_string($value) && trim($value) === '' ? null : $value;
            }
        }

        return $changed;
    }

    /**
     * A hook after validation and before anything is stored: false stops the save (a page that asks for confirmation
     * opens its dialog here and saves again from its confirm action).
     *
     * @param  array<string, mixed>  $changed  the keys that would be stored
     */
    protected function beforeSave(array $changed): bool
    {
        return true;
    }

    /**
     * Stores the changed keys, inside the save's transaction: a field error thrown here (a `ValidationException` keyed
     * `data.<name>`) rolls everything back. Hata's own pages call their actions.
     *
     * @param  array<string, mixed>  $changed
     */
    protected function persist(array $changed): void
    {
        app(SiteSettings::class)->put($changed);
    }

    /**
     * The page's form components, checked against the settings registry: a field named by an undefined key is a
     * mistake (thrown in `local` and `testing`, else left out and logged once), and an encrypted key on a field that
     * is not a `password()` is refused.
     *
     * @return list<mixed>
     *
     * @throws LogicException
     */
    protected function formComponents(): array
    {
        $settings = app(SiteSettings::class);
        $keep = function (Field $field) use ($settings): bool {
            if (! $field->holdsValue() || $settings->isDefined($this->settingKey($field))) {
                return true;
            }

            $this->problem("the field [{$field->name}] is not a defined site setting (SiteSettings::define()), so it is left out");

            return false;
        };
        $check = function (Field $field) use ($settings): void {
            if ($field->holdsValue() && $settings->definition($this->settingKey($field))?->encrypted === true && ! ($field instanceof TextInput && $field->isPassword)) {
                throw new LogicException("The settings page [{$this->key()}]: the field [{$field->name}] holds an encrypted setting, so it must be a TextInput::password(): any other field would send the secret to the browser.");
            }
        };
        $components = [];

        foreach (parent::formComponents() as $component) {
            $kept = $component instanceof Field || $component instanceof Container
                ? Schema::narrow($component, $keep, $check)
                : $component;

            if ($kept !== null) {
                $components[] = $kept;
            }
        }

        return $components;
    }

    /**
     * The values in effect of the form's value fields, by key; secrets are never read.
     *
     * @return array<string, mixed>
     */
    protected function valuesInEffect(): array
    {
        $settings = app(SiteSettings::class);
        $values = [];

        foreach ($this->form->valueFields() as $field) {
            if ($field instanceof TextInput && $field->isPassword) {
                continue;
            }

            $definition = $settings->definition($this->settingKey($field));

            if ($definition === null) {
                continue;
            }

            $values[$field->name] = $definition->config !== null ? config($definition->config) : $settings->value($this->settingKey($field));
        }

        return $values;
    }

    /**
     * The form's `password()` fields: never filled, stored only when typed.
     *
     * @return list<TextInput>
     */
    private function secretFields(): array
    {
        return array_values(array_filter($this->form->valueFields(), fn (Field $field): bool => $field instanceof TextInput && $field->isPassword));
    }

    /**
     * A mistake in the page's definition: thrown where a developer sees it (local and testing), elsewhere logged once
     * per process.
     */
    private function problem(string $problem): void
    {
        $message = "The settings page [{$this->key()}]: {$problem}.";

        if (app()->environment('local', 'testing')) {
            throw new LogicException($message);
        }

        if (isset(self::$warned[$message])) {
            return;
        }

        self::$warned[$message] = true;

        Log::warning($message);
    }

    /**
     * A value as Save compares it with `$loaded`.
     */
    private static function normalize(mixed $value): string
    {
        return match (true) {
            is_array($value) => (string) json_encode($value),
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => '',
        };
    }
}
