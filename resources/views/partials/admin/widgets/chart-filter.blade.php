{{-- The filter of a ChartWidget, at the end of its card's heading. --}}
<flux:select wire:model.live="filter" size="sm" class="max-w-48" :aria-label="__('hata::dashboard.chart_filter')">
    @foreach ($filters as $value => $label)
        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
    @endforeach
</flux:select>
