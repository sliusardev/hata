@props(['column', 'sortBy', 'direction', 'label' => null, 'sortAction' => 'sort'])

@if ($column->sort !== null)
    <flux:table.column sortable :sorted="$sortBy === $column->key" :direction="$direction" wire:click="{{ $sortAction }}('{{ $column->key }}')" :align="$column->align" :class="match ($column->visibleFrom) { 'md' => 'max-md:hidden', 'lg' => 'max-lg:hidden', 'xl' => 'max-xl:hidden', '2xl' => 'max-2xl:hidden', default => '' }">{{ $label ?? \Hata\Support\Translation\VendorTranslations::label($column->label) }}</flux:table.column>
@else
    <flux:table.column :align="$column->align" :class="match ($column->visibleFrom) { 'md' => 'max-md:hidden', 'lg' => 'max-lg:hidden', 'xl' => 'max-xl:hidden', '2xl' => 'max-2xl:hidden', default => '' }">{{ $label ?? \Hata\Support\Translation\VendorTranslations::label($column->label) }}</flux:table.column>
@endif
