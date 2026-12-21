{{--
    The body of a relation manager's slide-over (Hata\Resources\RelationManagers\Concerns\HasRelationDialog), drawn as
    the `modalContent()` of its create, edit, attach or associate in the runner's modal (`<x-hata::actions.modal />`,
    which draws the heading, Cancel and Submit): the form (`data`, the manager's own form() or the related resource's,
    the tie to the parent left out; on attach and associate the record to link) and a many-to-many's pivot fields
    (`pivot`) under it.
--}}
@php
    $dialogForm = $this->form;
    $dialogRecord = $this->formRecord();
    $pivotForm = $this->pivotFormInstance();
    $hasForm = $this->dialogHasForm();
    $dialogCard = 'space-y-6';
@endphp
<div class="space-y-6" data-test="relation-dialog">
    @if ($hasForm)
        <div class="space-y-6" data-test="relation-dialog-fields">
            @include('hata::partials.admin.forms.fields', ['form' => $dialogForm, 'column' => 'main', 'record' => $dialogRecord, 'card' => $dialogCard, 'bare' => true, 'keyPrefix' => 'relation-dialog'])
        </div>
    @endif

    @if ($pivotForm !== null)
        <div @class(['space-y-6', 'border-t border-zinc-200 pt-6 dark:border-zinc-700' => $hasForm]) data-test="relation-dialog-pivot">
            @if ($hasForm)
                <flux:heading size="sm" class="text-zinc-500 dark:text-zinc-400">{{ __('hata::resources.relations.modal.pivot') }}</flux:heading>
            @endif
            @include('hata::partials.admin.forms.fields', ['form' => $pivotForm, 'column' => 'main', 'record' => $dialogRecord, 'card' => $dialogCard, 'bare' => true, 'images' => [], 'keyPrefix' => 'relation-dialog-pivot'])
        </div>
    @endif
</div>
