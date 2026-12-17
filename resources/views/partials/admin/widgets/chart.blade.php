{{--
    The chart of a ChartWidget, drawn by the Alpine component `hataChart` (resources/js/chart-widget.js) from
    `data-chart-config` (JSON; with `data-chart-js` a JavaScript expression, JSON with the widget's raw JS), which it
    reads again after each Livewire update. The canvas is Livewire's to keep.
--}}
<div x-data="hataChart" data-chart-config="{{ $config }}" @if ($js) data-chart-js @endif>
    <div wire:ignore class="relative">
        <canvas x-ref="canvas" @if ($maxHeight !== null) style="max-height: {{ $maxHeight }}" @endif></canvas>
    </div>
</div>
