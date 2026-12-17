{{--
    A dashboard (Hata\Pages\Dashboard): the shared page header, the filters bar when its filters form has fields (each
    field live, its state in `filters`), and its widgets in one grid (partials/admin/widgets/grid), each told the
    filters as `pageFilters`; the empty state when the user sees no widget, or when every widget it drew hides itself
    in the browser (empty or dismissed notices: `.hata-widget-empty` after the grid, resources/css/app.css).
--}}
@php
    $grid = $this->widgetGrid();
@endphp

<x-hata::admin.content :width="$this->contentWidth()" class="flex h-full flex-1 flex-col gap-6" data-test="page-{{ $this->key() }}">
    <x-hata::admin.page-header :heading="$this->title()" :description="$this->getSubheading()" />

    @if ($this->hasFiltersForm())
        @php($filtersForm = $this->getFiltersForm())
        <section
            role="search"
            aria-label="{{ __('hata::dashboard.filters') }}"
            class="rounded-xl border border-zinc-200 bg-white p-4 shadow-xs sm:p-5 dark:border-zinc-700 dark:bg-zinc-900/40"
            data-test="dashboard-filters"
        >
            <div class="grid grid-cols-1 items-start gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($filtersForm->fields() as $field)
                    @include('hata::partials.admin.forms.field', [
                        'form' => $filtersForm,
                        'field' => $field,
                        'images' => [],
                        'locale' => $this->formLocale(),
                        'record' => null,
                        'context' => null,
                        'optionLabel' => $filtersForm->optionLabels(),
                        'afterField' => null,
                    ])
                @endforeach
            </div>
        </section>
    @endif

    @if ($grid->widgets !== [])
        {{ $grid->render() }}
    @endif
    <x-hata::admin.empty-state
        icon="squares-2x2"
        :heading="__('hata::dashboard.empty.heading')"
        :description="__('hata::dashboard.empty.text')"
        :class="$grid->widgets === [] ? null : 'hata-widget-empty'"
        data-test="dashboard-empty"
    />
</x-hata::admin.content>
