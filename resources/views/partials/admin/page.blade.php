{{--
    The view of a page (Hata\Pages\Page) that has no render() of its own: the shared page header and, when the page
    declares table() columns, the shared table of its records with its filters, as a resource's list draws them.
--}}
@php
    $columns = $this->tableColumns();
    $records = $columns !== [] ? $this->records : null;
    [$sortBy, $direction] = $columns !== [] ? $this->tableSort($columns, $this->defaultSort()) : ['', 'asc'];
@endphp

<x-hata::admin.content :width="$this->contentWidth()" class="space-y-6" data-test="page-{{ $this->key() }}">
    <x-hata::admin.page-header
        :heading="$this->title()"
        :description="$records !== null && $records->total() > 0 ? trans_choice('hata::resources.list.count', $records->total()) : null"
    />

    @if ($records !== null)
        <x-hata::admin.table :columns="$columns" :records="$records" :sort-by="$sortBy" :direction="$direction" :filtered="$this->isFiltered()">
            @if ($this->listFilters !== [])
                <x-slot:toolbar>
                    @include('hata::partials.admin.lists.filters')
                </x-slot:toolbar>
            @endif
        </x-hata::admin.table>
    @endif
</x-hata::admin.content>
