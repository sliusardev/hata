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

{{-- The page's header and notes; the form, its tabs, the Save bar, the leave guard and Ctrl/Cmd+S are the shared form's. --}}
<x-hata::admin.content section="themes" :natural="$this->hasTabs() ? '5xl' : '3xl'" class="space-y-6">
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
                <flux:subheading>{{ __('hata::themes.settings_page.description') }}</flux:subheading>
            </div>

            <x-hata::admin.content-width-toggle />
        </div>
    </div>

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
