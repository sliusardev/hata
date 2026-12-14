{{--
    The record's address on its form (Hata\Livewire\Admin\ResourceFormPage::addressCard()), drawn where the resource's
    `addressPlacement()` puts it: as a full-width field right under the title (`$inCard` false, the default, as
    content's form always had it), or inside the Address card in the side column (`$inCard` true,
    partials/admin/resources/address-card). The path in front of the slug shown read-only (following the parent fields
    in the browser, `adminForm`'s `addressPrefix()`), then the slug (`address.slug`; empty, it is made from the title
    on Save). A new record's slug follows its title while `address.follows` (a field's
    `afterStateUpdatedJs('followSlug($state)')`); typing one takes it over, emptying it lets it follow again. A saved
    record with an address shows it in full, with "Open on site" (a preview for an editor while it is not public).
    Receives $readOnly, $address (the card's data) and $inCard; reads nothing.
--}}
@php
    $inCard ??= false;
@endphp
<div class="space-y-3" @unless ($inCard) data-test="resource-address" @endunless>
    <flux:field>
        <flux:label>{{ __($inCard ? 'hata::resources.form.address.slug' : 'hata::resources.form.address.title') }}</flux:label>
        <x-hata::admin.address-input :prefix="$address['prefix']" :host="$address['host']" live="addressPrefix()" wire:model="address.slug" x-on:input="onSlugInput($event)" :disabled="$readOnly" :aria-label="__('hata::resources.form.address.slug')" data-test="resource-slug" />
        <flux:error name="address.slug" />
        @unless ($readOnly)
            @if ($this->recordId === null)
                @php
                    $follows = ($this->address['follows'] ?? false) === true;
                @endphp
                <div x-show="$wire.address.follows" @unless ($follows) x-cloak @endunless data-test="resource-slug-follows">
                    <flux:description>{{ __('hata::resources.form.address.follows') }}</flux:description>
                </div>
                <div x-show="! $wire.address.follows" @if ($follows) x-cloak @endif>
                    <flux:description>{{ __('hata::resources.form.address.empty_hint') }}</flux:description>
                </div>
            @else
                <flux:description>{{ __('hata::resources.form.address.empty_hint') }}</flux:description>
            @endif
        @endunless
    </flux:field>

    @unless ($address['hasBase'])
        <flux:text class="text-xs" data-test="resource-address-no-page">{{ __('hata::resources.form.address.no_page') }}</flux:text>
    @endunless

    @if ($address['url'] !== null && $address['open'])
        @if ($inCard)
            <div class="space-y-3 border-t border-zinc-200 pt-4 dark:border-zinc-700" data-test="resource-address-url">
                <div>
                    <flux:text class="text-xs">{{ __('hata::resources.form.address.url') }}</flux:text>
                    <a href="{{ $address['url'] }}" target="_blank" rel="noopener" class="mt-1 block text-sm font-medium break-all text-zinc-800 hover:underline dark:text-white">{{ $address['url'] }}</a>
                </div>
                <flux:button size="sm" class="w-full" :href="$address['url']" target="_blank" rel="noopener" icon:trailing="arrow-top-right-on-square" data-test="open-on-site">
                    {{ $address['public'] ? __('hata::resources.form.address.open') : __('hata::resources.form.address.preview') }}
                </flux:button>
            </div>
        @else
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1" data-test="resource-address-url">
                <flux:text class="text-xs">{{ __('hata::resources.form.address.url') }}:</flux:text>
                <a href="{{ $address['url'] }}" target="_blank" rel="noopener" class="min-w-0 text-sm font-medium break-all text-zinc-800 hover:underline dark:text-white">{{ $address['url'] }}</a>
                <flux:button size="xs" variant="ghost" :href="$address['url']" target="_blank" rel="noopener" icon:trailing="arrow-top-right-on-square" data-test="open-on-site">
                    {{ $address['public'] ? __('hata::resources.form.address.open') : __('hata::resources.form.address.preview') }}
                </flux:button>
            </div>
        @endif
    @endif
</div>
