{{--
    The view of a page (Hata\Pages\Page) that has no render() of its own: the shared page header (with Save when the
    page has a form), the page's form when form() has fields (`{{ $this->form }}`, partials/admin/forms/form), and,
    when the page's target (`pages.<key>`) has columns (its table(), compiled when it registered, and a module's), the
    shared table of its records with its filters, its row actions (recordActions() and a module's: inline ones and the
    "⋮" menu) and their confirmation dialog, as a resource's list draws them (`partials/admin/lists/table`). With a form the central area is 7xl when the form has a side column, else 3xl, as a resource's form;
    the page's maxContentWidth() decides first.
--}}
@php
    $hasForm = $this->hasForm();
    $columns = $this->listColumns;
    $records = $columns !== [] ? $this->getTableRecords() : null;
    [$sortBy, $direction] = $columns !== [] ? $this->tableSort($columns, $this->defaultSort()) : ['', 'asc'];
    $width = $hasForm ? $this->contentWidth($this->form->groups('side') !== [] ? '7xl' : '3xl') : $this->contentWidth();
@endphp

<x-hata::admin.content :width="$width" class="space-y-6" data-test="page-{{ $this->key() }}">
    <x-hata::admin.page-header
        :heading="$this->title()"
        :description="$records !== null && $records->total() > 0 ? trans_choice('hata::resources.list.count', $records->total()) : null"
    >
        @if ($hasForm)
            <x-slot:actions>
                <flux:button type="submit" form="page-form" variant="primary" data-test="save-page">{{ __('hata::forms.save') }}</flux:button>
            </x-slot:actions>
        @endif
    </x-hata::admin.page-header>

    @if ($hasForm)
        {{ $this->form }}
    @endif

    @if ($records !== null)
        @php($filtered = $this->isFiltered())
        @include('hata::partials.admin.lists.table', [
            'columns' => $columns,
            'records' => $records,
            'context' => $this->listContext(),
            'sortBy' => $sortBy,
            'direction' => $direction === 'desc' ? 'desc' : 'asc',
            'selectable' => false,
            'rowUrl' => null,
            'filtered' => $filtered,
            'emptyIcon' => $filtered ? 'magnifying-glass' : 'inbox',
            'emptyHeading' => $filtered ? __('hata::resources.list.no_results.title') : __('hata::resources.table.empty.title'),
            'emptyText' => $filtered ? __('hata::resources.list.no_results.description') : __('hata::resources.table.empty.description'),
        ])
    @endif
</x-hata::admin.content>
