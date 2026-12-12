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
    $tabs = $this->tabs();
    $openTab = collect($tabs)->firstWhere('key', $tab);
    $fields = $this->openFields();
    $images = $this->hasRichText() ? $this->editorImages : [];
    $languages = $this->languages();
    $defaultCode = app(Hata\Support\Localization\ContentLocales::class)->defaultCode();
    $card = 'rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40';
@endphp

{{-- One guard for leaving the page and for switching tabs (navigation to `?tab=`), as on the Site settings page. --}}
<x-hata::admin.content
    section="themes"
    :natural="$tabs === [] ? '3xl' : '5xl'"
    class="space-y-6"
    x-data="{
        pendingUrl: null,
        leaving: false,
        isDirty() {
            const form = document.querySelector('[data-theme-settings-form]');

            return form !== null && (Alpine.$data(form)?.isDirty?.() ?? false);
        },
        leave() {
            this.leaving = true;
            $flux.modal('leave-theme-settings').close();
            Livewire.navigate(this.pendingUrl);
        },
    }"
    x-on:livewire:navigate.document="if (! leaving && ! $event.detail.history && isDirty()) { $event.preventDefault(); pendingUrl = $event.detail.url.toString(); $flux.modal('leave-theme-settings').show(); }"
    x-on:beforeunload.window="if (! leaving && isDirty()) { $event.preventDefault(); $event.returnValue = ''; }"
>
    <div class="space-y-3">
        @if (\Illuminate\Support\Facades\Route::has('admin.pages.themes'))
            <flux:button size="sm" variant="ghost" icon="arrow-left" :href="route('admin.pages.themes')" wire:navigate class="-ms-2" data-test="theme-settings-back">
                {{ __('hata::themes.title') }}
            </flux:button>
        @endif

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:heading size="xl" level="1" class="break-words">{{ __('hata::themes.settings_page.title', ['name' => $name]) }}</flux:heading>
                    @if ($this->isActive())
                        <flux:badge size="sm" color="green" icon="check">{{ __('hata::themes.active') }}</flux:badge>
                    @endif
                </div>
                <flux:subheading>{{ $tabs === [] ? __('hata::themes.settings_page.description') : __('hata::themes.settings_page.description_tabs') }}</flux:subheading>
            </div>

            <x-hata::admin.content-width-toggle />
        </div>
    </div>

    @unless ($this->isActive())
        <flux:callout icon="information-circle" variant="secondary" data-test="theme-settings-inactive">
            <flux:callout.text>{{ __('hata::themes.settings_page.inactive', ['name' => $name]) }}</flux:callout.text>
        </flux:callout>
    @endunless

    @if ($tabs !== [])
        {{-- The tabs: a list at the side from a tablet up, a row that scrolls on a phone. --}}
        <flux:navbar scrollable class="-mx-3 border-b border-zinc-200 px-0 md:hidden dark:border-zinc-700" data-test="theme-settings-tabs-row">
            @foreach ($tabs as $item)
                <flux:navbar.item :icon="$item['icon']" :href="route('admin.pages.themes.settings', ['key' => $key, 'tab' => $item['key']])" :current="$tab === $item['key']" wire:navigate wire:key="theme-tab-row-{{ $item['key'] }}">
                    {{ $item['label'] }}
                </flux:navbar.item>
            @endforeach
        </flux:navbar>
    @endif

    <div @class(['flex items-start gap-8 lg:gap-10' => $tabs !== []])>
        @if ($tabs !== [])
            <div class="sticky top-4 w-52 shrink-0 max-md:hidden">
                <flux:navlist aria-label="{{ __('hata::themes.settings_page.tabs') }}" data-test="theme-settings-tabs">
                    @foreach ($tabs as $item)
                        <flux:navlist.item :icon="$item['icon']" :href="route('admin.pages.themes.settings', ['key' => $key, 'tab' => $item['key']])" :current="$tab === $item['key']" wire:navigate wire:key="theme-tab-{{ $item['key'] }}" data-test="theme-settings-tab-{{ $item['key'] }}">
                            {{ $item['label'] }}
                        </flux:navlist.item>
                    @endforeach
                </flux:navlist>
            </div>
        @endif

        <form
            wire:submit="save"
            data-theme-settings-form
            x-data="{
                isDirty() {
                    const values = $wire.values ?? {};
                    const saved = $wire.saved ?? {};
                    const text = (value) => value === null || value === undefined ? '' : (typeof value === 'object' ? JSON.stringify(value) : String(value));

                    return Object.keys(values).some((field) => text(values[field]) !== text(saved[field]));
                },
            }"
            @class(['space-y-6', 'min-w-0 max-w-3xl flex-1' => $tabs !== []])
            data-content-grow
        >
            @if ($openTab !== null)
                <flux:heading size="lg" level="2" data-test="theme-settings-tab-heading">{{ $openTab['label'] }}</flux:heading>
            @endif

            <div class="{{ $card }} p-5" data-test="theme-settings-card">
                <div class="space-y-6">
                    @foreach ($fields as $field)
                        @if ($field->isTranslatable)
                            <div class="space-y-4" wire:key="theme-field-{{ $field->name }}" data-test="theme-field-{{ $field->name }}">
                                @foreach ($languages as $language)
                                    <div wire:key="theme-field-{{ $field->name }}-{{ $language->code }}">
                                        @include($field->viewName(), [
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
                                @include($field->viewName(), [
                                    'field' => $field,
                                    'model' => 'values.'.$field->name,
                                    'readOnly' => false,
                                    'images' => $images,
                                    'locale' => $defaultCode,
                                    'fieldLabel' => $this->fieldLabel($field),
                                    'optionLabel' => $this->optionLabel(...),
                                ])
                            </div>
                        @endif
                    @endforeach
                </div>

                <flux:error name="values" :deep="false" />
            </div>

            <div class="flex justify-end">
                <flux:button variant="primary" type="submit" data-test="theme-settings-save">
                    {{ __('hata::common.actions.save') }}
                </flux:button>
            </div>
        </form>
    </div>

    <flux:modal name="leave-theme-settings" class="max-w-md md:min-w-md">
        <div class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('hata::themes.settings_page.unsaved.heading') }}</flux:heading>
                <flux:text>{{ __('hata::themes.settings_page.unsaved.leave_body') }}</flux:text>
            </div>

            <div class="flex justify-end gap-3">
                <flux:modal.close>
                    <flux:button variant="outline">{{ __('hata::common.actions.cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" x-on:click="leave()" data-test="theme-settings-leave">
                    {{ __('hata::themes.settings_page.unsaved.leave') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>

    @if ($this->hasRichText())
        <livewire:hata::media-picker detached accept="image" key="theme-settings-detached-picker" />
    @endif
</x-hata::admin.content>
