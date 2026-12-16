{{--
    A grid of widgets (Hata\Widgets\WidgetGrid): its columns and each cell's span as inline custom properties, read by
    `.hata-widget-grid` in resources/css/app.css. Each widget mounts with the grid's props, a lazy one in the grid's
    one bundled request; a widget whose class hides it is left out.
--}}
<div class="hata-widget-grid" style="{{ $grid->style() }}" data-test="widget-grid">
    @foreach ($grid->widgets as $widget)
        @php($cell = $grid->cell($widget))
        @continue($cell === null)
        <div class="hata-widget-cell min-w-0" @if (($cellStyle = $grid->cellStyle($widget)) !== '') style="{{ $cellStyle }}" @endif wire:key="widget-cell-{{ $widget->key }}" data-test="widget" data-widget="{{ $widget->key }}">
            @livewire($cell['component'], $cell['params'], key('widget-'.$widget->key))
        </div>
    @endforeach
</div>
