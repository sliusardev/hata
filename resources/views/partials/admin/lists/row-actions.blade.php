{{-- The registered row actions (Hata::rowActions()) in a row's "⋮" menu, after the list's own items. Needs the HasListExtensions trait; receives `record`, the list's `context` and `hasOwn` (whether the menu has items before them). An action with a `view` is drawn by it (with `record`, `context`, `action` and `wireKey`, the `wire:key` for its item). The list skips the include when no action is registered. --}}
@php($visibleRowActions = array_filter($this->listRowActions, fn ($action): bool => $action->allows(auth()->user(), $record, $context)))
@if ($visibleRowActions !== [])
    @if ($hasOwn)
        <flux:menu.separator />
    @endif
    @foreach ($visibleRowActions as $action)
        @if ($action->view !== null)
            @include($action->view, ['record' => $record, 'context' => $context, 'action' => $action, 'wireKey' => 'row-action-'.$action->key.'-'.$record->getKey()])
        @elseif ($action->isLink())
            <flux:menu.item :icon="$action->icon" :href="($action->url)($record, $context)" :target="$action->newTab ? '_blank' : null" wire:key="row-action-{{ $action->key }}-{{ $record->getKey() }}" data-test="row-action-{{ $action->key }}-{{ $record->getKey() }}">{{ \Hata\Support\Translation\VendorTranslations::label($action->label) }}</flux:menu.item>
        @else
            <flux:menu.item :icon="$action->icon" :variant="$action->danger ? 'danger' : null" wire:click="confirmRowAction({{ \Illuminate\Support\Js::from($action->key) }}, {{ \Illuminate\Support\Js::from($record->getKey()) }})" wire:key="row-action-{{ $action->key }}-{{ $record->getKey() }}" data-test="row-action-{{ $action->key }}-{{ $record->getKey() }}">{{ \Hata\Support\Translation\VendorTranslations::label($action->label) }}</flux:menu.item>
        @endif
    @endforeach
@endif
