{{--
    A relation manager's header actions (create, attach, associate and the ones it adds: a link, a button, or a button
    that asks first in the manager's dialog), at the right end of its table's toolbar row (`TableView::$toolbarActions`).
    Receives $actions (list of RowAction), $owner (the parent record) and $context (the list's ListContext).
--}}
<div class="flex flex-wrap items-center gap-2" data-test="relation-header-actions">
    @foreach ($actions as $headerAction)
        @php($variant = $headerAction->color === 'primary' ? 'primary' : ($headerAction->color === 'danger' ? 'danger' : 'outline'))
        @php($headerLabel = Hata\Support\Translation\VendorTranslations::label($headerAction->label))
        @php($headerIcon = $headerAction->icon !== '' ? $headerAction->icon : null)
        @if ($headerAction->isLink() && $headerAction->newTab)
            <flux:button size="sm" :variant="$variant" :icon="$headerIcon" :href="$headerAction->urlFor($owner, $context)" target="_blank" wire:key="header-action-{{ $headerAction->key }}" data-test="relation-action-{{ $headerAction->key }}">{{ $headerLabel }}</flux:button>
        @elseif ($headerAction->isLink())
            <flux:button size="sm" :variant="$variant" :icon="$headerIcon" :href="$headerAction->urlFor($owner, $context)" wire:navigate wire:key="header-action-{{ $headerAction->key }}" data-test="relation-action-{{ $headerAction->key }}">{{ $headerLabel }}</flux:button>
        @else
            <flux:button size="sm" :variant="$variant" :icon="$headerIcon" wire:click="{{ $headerAction->isConfirmationRequired() ? 'confirmHeaderAction' : 'runHeaderAction' }}({{ Illuminate\Support\Js::from($headerAction->key) }})" wire:key="header-action-{{ $headerAction->key }}" data-test="relation-action-{{ $headerAction->key }}">{{ $headerLabel }}</flux:button>
        @endif
    @endforeach
</div>
