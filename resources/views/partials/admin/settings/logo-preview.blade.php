{{--
    Site settings → Appearance (the Placeholders `logo_preview_light` and `logo_preview_dark` of AppearanceSettingsPage;
    the variant is the end of the field's name): the logo on its theme's background, the file in the slot's picker
    before Save (`chosenLogos`), else what the layouts show now (the other theme's logo or the default mark), and
    "The logo file is missing." with Remove while the stored logo's file is gone. Picking a file re-renders the page
    once, so the preview follows it.
--}}
@php
    $variant = Illuminate\Support\Str::afterLast($field->name, '_');
    $chosenLogo = $this->chosenLogos[$variant] ?? null;
@endphp
<div class="space-y-3" x-init="$wire.$watch('data.logo_{{ $variant }}', () => $wire.$refresh())">
    <div @class([
        'flex h-24 items-center justify-center rounded-lg border px-4',
        'border-zinc-200 bg-zinc-50' => $variant === 'light',
        'border-zinc-700 bg-zinc-900' => $variant === 'dark',
    ])>
        @if ($chosenLogo)
            <img src="{{ $chosenLogo->url() }}" alt="" class="h-12 w-auto max-w-full object-contain" data-test="logo-preview-{{ $variant }}" />
        @else
            <div class="text-center">
                @if (Hata\Support\Settings\SiteLogo::isCustom())
                    <img src="{{ Hata\Support\Settings\SiteLogo::url($variant) }}" alt="" class="mx-auto h-12 w-auto max-w-full object-contain opacity-60" />
                @else
                    <span @class([
                        'mx-auto flex size-12 items-center justify-center rounded-md',
                        'bg-neutral-800 text-white' => $variant === 'light',
                        'bg-white text-neutral-800' => $variant === 'dark',
                    ])>
                        <x-hata::app-logo-icon class="size-[72%]" />
                    </span>
                @endif
                <flux:text class="mt-1 text-xs {{ $variant === 'dark' ? 'text-zinc-400!' : '' }}">
                    {{ Hata\Support\Settings\SiteLogo::isCustom() ? __('hata::site_settings.logo.uses_other') : __('hata::site_settings.logo.default') }}
                </flux:text>
            </div>
        @endif
    </div>

    @if ($this->logoIsMissing($variant))
        <div class="flex items-center gap-3" data-test="logo-missing-{{ $variant }}">
            <flux:text size="sm" class="flex-1">{{ __('hata::site_settings.logo.missing') }}</flux:text>
            <flux:button type="button" size="sm" variant="ghost" wire:click="removeLogo('{{ $variant }}')">{{ __('hata::site_settings.logo.remove_missing') }}</flux:button>
        </div>
    @endif
</div>
