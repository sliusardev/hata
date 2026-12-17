{{--
    A relation manager's table (Hata\Resources\RelationManagers\RelationManager): its own tabs over it when it has two
    or more (`HasListTabs`, the open one in the manager's state), then the shared table (`{{ $this->table }}`: search,
    filters, rows linked to the related records' edit pages, row and bulk actions, pagination, the empty state). Its
    heading or tab under the record is the edit page's (partials/admin/relations/tabs).
--}}
<div class="space-y-4" data-test="relation-manager" data-relationship="{{ $this->getRelationshipName() }}">
    @if ($this->showsTabs())
        @include('hata::partials.admin.lists.tabs', [
            'tabs' => $this->tabs(),
            'counts' => $this->tabCounts(),
            'active' => $this->openTabKey(),
            'label' => __('hata::resources.relations.tabs_label', ['title' => $this->getTitle()]),
        ])
    @endif

    {{ $this->table }}
</div>
