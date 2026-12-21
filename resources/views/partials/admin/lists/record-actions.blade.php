{{--
    A record's actions in its row or card (Hata\Actions: the list's `record` placement, `HasListExtensions`): those the
    user may see for this record, each given it; the inline ones (`button()`, `link()`, `iconButton()`) and the
    groups, then the "⋮" menu of the rest (decision 35). Drawn by `partials/admin/lists/records` and `grid`.

    Variables: `record`, `actions` (`listRecordActions($record)`), optional `part` (`inline` or `menu` alone; both by
    default).
--}}
@php
    $part ??= null;
    $recordContext = $this->listActionContext('record', $record);
@endphp
@if ($part !== 'menu')
    @foreach ($actions['inline'] as $recordItem)
        @if ($recordItem instanceof \Hata\Actions\ActionGroup)
            <x-hata::actions.group :group="$recordItem" :context="$recordContext" wire:key="row-group-{{ $loop->index }}-{{ $record->getKey() }}" data-test="row-group-{{ $loop->index }}-{{ $record->getKey() }}" />
        @else
            <x-hata::actions.button :action="$recordItem->record($record)" :context="$recordContext" wire:key="row-action-{{ $recordItem->getName() }}-{{ $record->getKey() }}" data-test="row-action-{{ $recordItem->getName() }}-{{ $record->getKey() }}" />
        @endif
    @endforeach
@endif
@if ($part !== 'inline' && $actions['menu'] !== [])
    <x-hata::admin.row-actions data-test="record-actions-{{ $record->getKey() }}">
        @foreach ($actions['menu'] as $recordItem)
            <x-hata::actions.button :action="$recordItem->record($record)" :context="$recordContext" as="item" wire:key="row-action-{{ $recordItem->getName() }}-{{ $record->getKey() }}" data-test="row-action-{{ $recordItem->getName() }}-{{ $record->getKey() }}" />
        @endforeach
    </x-hata::admin.row-actions>
@endif
