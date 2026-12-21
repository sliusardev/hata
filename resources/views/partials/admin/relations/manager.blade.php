{{--
    A relation manager's table (Hata\Resources\RelationManagers\RelationManager): its own tabs over it when it has two
    or more (`HasListTabs`, the open one in the manager's state), then the shared table (`{{ $this->table }}`: search,
    filters and the manager's header actions at the right end of that row (partials/admin/relations/header-actions),
    rows linked to the related records' edit pages, row and bulk actions, pagination, the empty state, and the runner's
    modal: confirmations and the slide-over of its create, edit, attach and associate, partials/admin/relations/dialog).
    Its heading or tab under the record is the edit page's (partials/admin/relations/tabs).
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
