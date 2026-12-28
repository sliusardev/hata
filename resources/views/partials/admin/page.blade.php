{{--
    The view of a page (Hata\Pages\Page) that has no render() of its own: the shared page header (with Save when the
    page has a form), the page's form when form() has fields (`{{ $this->form }}`, partials/admin/forms/form), and,
    when the page's target (`pages.<key>`) has columns (its table(), compiled when it registered, and a module's), the
    shared table of its records with its filters, its row actions (recordActions() and a module's: inline ones and the
    "⋮" menu) and their confirmation dialog, as a resource's list draws them (`{{ $this->table }}`, the page's
    TableView), under its tab bar when it has two tabs or more (getTabs(), partials/admin/lists/tabs). With a form the central area is 7xl when the form has a side column, else 3xl, as a resource's form
    (naturalContentWidth()); the page's maxContentWidth(), then its cluster's, decide first. The header widgets
    (getHeaderWidgets() and a module's, `pages.<key>`) are drawn by the shared header, the footer widgets by the
    central area (Hata\Widgets\HasPageWidgets), as on any page.
--}}
@php
    $hasForm = $this->hasForm();
    $columns = $this->listColumns;
    $records = $columns !== [] ? $this->getTableRecords() : null;
    $width = $this->contentWidth($this->naturalContentWidth());
@endphp

<x-hata::admin.content :width="$width" class="space-y-6" data-test="page-{{ $this->key() }}">
    <x-hata::admin.page-header
        :heading="$this->title()"
        :description="$records !== null && $records->total() > 0 ? trans_choice('hata::resources.list.count', $records->total()) : null"
    >
        @if ($hasForm && ! $this->formReadOnly())
            <x-slot:actions>
                <flux:button type="submit" form="page-form" variant="primary" wire:loading.attr="disabled" wire:target="save" data-test="save-page">{{ __('hata::forms.save') }}</flux:button>
            </x-slot:actions>
        @endif
    </x-hata::admin.page-header>

    @if ($hasForm)
        {{ $this->form }}
    @endif

    @if ($records !== null)
        @if ($this->showsTabs())
            @include('hata::partials.admin.lists.tabs', [
                'tabs' => $this->tabs(),
                'counts' => $this->tabCounts(),
                'active' => $this->openTabKey(),
                'label' => $this->title(),
            ])
        @endif

        {{ $this->table }}
    @endif
</x-hata::admin.content>
