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
    $name = $this->themeName();
@endphp

{{-- The page's header (with the page's widgets, `pages.theme-settings`) and notes; the form, its tabs, the Save bar, the leave guard and Ctrl/Cmd+S are the shared form's. --}}
<x-hata::admin.content section="themes" :natural="$this->hasTabs() ? '5xl' : '3xl'" class="space-y-6">
    <x-hata::admin.page-header
        :heading="__('hata::themes.settings_page.title', ['name' => $name])"
        :description="__('hata::themes.settings_page.description')"
        :back-url="\Illuminate\Support\Facades\Route::has('admin.pages.themes') ? route('admin.pages.themes') : null"
        :back-label="__('hata::themes.title')"
    >
        @if ($this->isActive())
            <x-slot:below>
                <flux:badge size="sm" color="green" icon="check" data-test="theme-settings-active">{{ __('hata::themes.active') }}</flux:badge>
            </x-slot:below>
        @endif
    </x-hata::admin.page-header>

    @unless ($this->isActive())
        <flux:callout icon="information-circle" variant="secondary" data-test="theme-settings-inactive">
            <flux:callout.text>{{ __('hata::themes.settings_page.inactive', ['name' => $name]) }}</flux:callout.text>
        </flux:callout>
    @endunless

    {{-- The row too large to store (ThemeSettings::put()). --}}
    <flux:error name="values" :deep="false" />

    <div data-test="theme-settings-form">
        {{ $this->form }}
    </div>
</x-hata::admin.content>
