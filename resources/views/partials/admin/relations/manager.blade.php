{{--
    A relation manager's table (Hata\Resources\RelationManagers\RelationManager): its own tabs over it when it has two
    or more (`HasListTabs`, the open one in the manager's state) with its header actions beside them (create, attach,
    associate and the ones it adds: a link, a button, or a button that asks first in the manager's dialog), then the
    shared table (`{{ $this->table }}`: search, filters, rows linked to the related records' edit pages, row and bulk
    actions, pagination, the empty state) and the manager's dialog (partials/admin/relations/modal). Its heading or tab
    under the record is the edit page's (partials/admin/relations/tabs).
--}}
@php
    $headerActions = $this->headerActions();
    $showsTabs = $this->showsTabs();
    $owner = $headerActions !== [] ? $this->ownerRecord() : null;
@endphp
<div class="space-y-4" data-test="relation-manager" data-relationship="{{ $this->getRelationshipName() }}">
    @if ($showsTabs || $headerActions !== [])
        <div @class(['flex flex-wrap items-end gap-3', 'justify-end' => ! $showsTabs])>
            @if ($showsTabs)
                <div class="min-w-0 flex-1">
                    @include('hata::partials.admin.lists.tabs', [
                        'tabs' => $this->tabs(),
                        'counts' => $this->tabCounts(),
                        'active' => $this->openTabKey(),
                        'label' => __('hata::resources.relations.tabs_label', ['title' => $this->getTitle()]),
                    ])
                </div>
            @endif
            @if ($headerActions !== [])
                <div @class(['flex flex-wrap items-center gap-2', 'pb-2' => $showsTabs]) data-test="relation-header-actions">
                    @foreach ($headerActions as $headerAction)
                        @php($variant = $headerAction->color === 'primary' ? 'primary' : ($headerAction->color === 'danger' ? 'danger' : 'outline'))
                        @php($headerLabel = Hata\Support\Translation\VendorTranslations::label($headerAction->label))
                        @php($headerIcon = $headerAction->icon !== '' ? $headerAction->icon : null)
                        @if ($headerAction->isLink() && $headerAction->newTab)
                            <flux:button size="sm" :variant="$variant" :icon="$headerIcon" :href="$headerAction->urlFor($owner, $this->listContext())" target="_blank" wire:key="header-action-{{ $headerAction->key }}" data-test="relation-action-{{ $headerAction->key }}">{{ $headerLabel }}</flux:button>
                        @elseif ($headerAction->isLink())
                            <flux:button size="sm" :variant="$variant" :icon="$headerIcon" :href="$headerAction->urlFor($owner, $this->listContext())" wire:navigate wire:key="header-action-{{ $headerAction->key }}" data-test="relation-action-{{ $headerAction->key }}">{{ $headerLabel }}</flux:button>
                        @else
                            <flux:button size="sm" :variant="$variant" :icon="$headerIcon" wire:click="{{ $headerAction->isConfirmationRequired() ? 'confirmHeaderAction' : 'runHeaderAction' }}({{ Illuminate\Support\Js::from($headerAction->key) }})" wire:key="header-action-{{ $headerAction->key }}" data-test="relation-action-{{ $headerAction->key }}">{{ $headerLabel }}</flux:button>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    {{ $this->table }}

    @include('hata::partials.admin.relations.modal')
</div>
