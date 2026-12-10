{{-- The registered filters of a list (Hata::filters()), drawn like the list's own selects. Needs the HasListExtensions trait. --}}
@foreach ($this->listFilters as $filter)
    <x-hata::admin.searchable-select class="w-full sm:max-w-52" wire:key="list-filter-{{ $filter->key }}">
        <flux:select wire:model.live="filters.{{ $filter->key }}" :aria-label="\Hata\Support\Translation\VendorTranslations::label($filter->label)" data-test="list-filter-{{ $filter->key }}">
            <flux:select.option value="">{{ $filter->placeholder !== null ? \Hata\Support\Translation\VendorTranslations::label($filter->placeholder) : __('hata::common.filters.all', ['label' => \Hata\Support\Translation\VendorTranslations::label($filter->label)]) }}</flux:select.option>
            @foreach ($this->listFilterOptions[$filter->key] as $value => $label)
                <flux:select.option :value="(string) $value" wire:key="list-filter-{{ $filter->key }}-{{ $value }}">{{ \Hata\Support\Translation\VendorTranslations::label($label) }}</flux:select.option>
            @endforeach
        </flux:select>
    </x-hata::admin.searchable-select>
@endforeach
