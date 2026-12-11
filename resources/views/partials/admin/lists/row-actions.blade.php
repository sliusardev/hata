{{-- The registered row actions (Hata::rowActions()) in a row's "⋮" menu, after the list's own items. Needs the HasListExtensions trait; receives `record`, the list's `context`, `hasOwn` (whether the menu has items before them) and optional `inlineDrawn` (the row draws the inline actions itself, `partials/admin/lists/inline-actions`, so the menu skips them; elsewhere they fall back to menu items). An action with a `view` is drawn by it (with `record`, `context`, `action` and `wireKey`, the `wire:key` for its item). Closures are evaluated for the live page (`$this`). The list skips the include when no action is registered. --}}
@php($visibleRowActions = array_filter($this->listRowActions, fn ($action): bool => ! (($inlineDrawn ?? false) && $action->isInline()) && $action->allows(auth()->user(), $record, $context, $this)))
@if ($visibleRowActions !== [])
    @if ($hasOwn)
        <flux:menu.separator />
    @endif
    @foreach ($visibleRowActions as $action)
        @if ($action->view !== null)
            @include($action->view, ['record' => $record, 'context' => $context, 'action' => $action, 'wireKey' => 'row-action-'.$action->key.'-'.$record->getKey()])
        @elseif ($action->isLink())
            <flux:menu.item :icon="$action->icon ?: null" :href="$action->urlFor($record, $context, $this)" :target="$action->newTab ? '_blank' : null" wire:key="row-action-{{ $action->key }}-{{ $record->getKey() }}" data-test="row-action-{{ $action->key }}-{{ $record->getKey() }}">{{ \Hata\Support\Translation\VendorTranslations::label($action->label) }}</flux:menu.item>
        @else
            <flux:menu.item :icon="$action->icon ?: null" :variant="$action->danger ? 'danger' : null" wire:click="confirmRowAction({{ \Illuminate\Support\Js::from($action->key) }}, {{ \Illuminate\Support\Js::from($record->getKey()) }})" wire:key="row-action-{{ $action->key }}-{{ $record->getKey() }}" data-test="row-action-{{ $action->key }}-{{ $record->getKey() }}">{{ \Hata\Support\Translation\VendorTranslations::label($action->label) }}</flux:menu.item>
        @endif
    @endforeach
@endif
