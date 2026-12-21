{{--
    A relation manager's header actions (create, attach, associate and the ones it adds), at the right end of its
    table's toolbar row (`TableView::$toolbarActions`), each sent to the manager's runner as a `header` action (a link
    goes where it leads). Receives $actions (`HasRelationActions::headerActions()`: given the parent record).
--}}
<div class="flex flex-wrap items-center gap-2" data-test="relation-header-actions">
    @foreach ($actions as $headerAction)
        <x-hata::actions.button
            :action="$headerAction"
            :context="['placement' => 'header']"
            size="base"
            wire:key="header-action-{{ $headerAction->getName() }}"
            data-test="relation-action-{{ $headerAction->getName() }}"
        />
    @endforeach
</div>
