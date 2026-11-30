<?php

use Hata\Livewire\Admin\ThemeSettingsPage;
use Livewire\Attributes\Layout;

new #[Layout('hata::layouts.app')] class extends ThemeSettingsPage {
    public function render(): mixed
    {
        return $this->view()->title(__('hata::themes.settings_page.title', ['name' => $this->themeName()]));
    }
}; ?>

@php
    $theme = $this->theme;
    $name = $this->themeName();
    $images = $this->hasRichText() ? $this->editorImages : [];
    $languages = $this->languages();
    $card = 'rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40';
@endphp

<section class="w-full max-w-3xl space-y-6">
    <div class="space-y-3">
        <flux:button size="sm" variant="ghost" icon="arrow-left" :href="route('admin.themes.index')" wire:navigate class="-ms-2" data-test="theme-settings-back">
            {{ __('hata::themes.title') }}
        </flux:button>

        <div>
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="xl" level="1" class="break-words">{{ __('hata::themes.settings_page.title', ['name' => $name]) }}</flux:heading>
                @if ($this->isActive())
                    <flux:badge size="sm" color="green" icon="check">{{ __('hata::themes.active') }}</flux:badge>
                @endif
            </div>
            <flux:subheading>{{ __('hata::themes.settings_page.description') }}</flux:subheading>
        </div>
    </div>

    @unless ($this->isActive())
        <flux:callout icon="information-circle" variant="secondary" data-test="theme-settings-inactive">
            <flux:callout.text>{{ __('hata::themes.settings_page.inactive', ['name' => $name]) }}</flux:callout.text>
        </flux:callout>
    @endunless

    <form wire:submit="save" class="space-y-6">
        <div class="{{ $card }} p-5" data-test="theme-settings-card">
            <div class="space-y-6">
                @foreach ($theme->settings as $field)
                    @if ($field->isTranslatable)
                        <div class="space-y-4" wire:key="theme-field-{{ $field->name }}" data-test="theme-field-{{ $field->name }}">
                            @foreach ($languages as $language)
                                <div wire:key="theme-field-{{ $field->name }}-{{ $language->code }}">
                                    @include('hata::partials.admin.content.fields.'.$field->view(), [
                                        'field' => $field,
                                        'model' => 'values.'.$field->name.'.'.$language->code,
                                        'readOnly' => false,
                                        'images' => $images,
                                        'locale' => $language->code,
                                        'fieldLabel' => $this->languageLabel($field, $language),
                                        'optionLabel' => $this->optionLabel(...),
                                    ])
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div wire:key="theme-field-{{ $field->name }}" data-test="theme-field-{{ $field->name }}">
                            @include('hata::partials.admin.content.fields.'.$field->view(), [
                                'field' => $field,
                                'model' => 'values.'.$field->name,
                                'readOnly' => false,
                                'images' => $images,
                                'locale' => app(Hata\Support\Localization\ContentLocales::class)->defaultCode(),
                                'fieldLabel' => $this->fieldLabel($field),
                                'optionLabel' => $this->optionLabel(...),
                            ])
                        </div>
                    @endif
                @endforeach
            </div>

            <flux:error name="values" />
        </div>

        <div class="flex justify-end">
            <flux:button variant="primary" type="submit" data-test="theme-settings-save">
                {{ __('hata::common.actions.save') }}
            </flux:button>
        </div>
    </form>

    @if ($this->hasRichText())
        <livewire:hata::media-picker detached accept="image" key="theme-settings-detached-picker" />
    @endif
</section>
