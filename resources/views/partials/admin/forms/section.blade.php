{{--
    A Section of a form (Hata\Forms\Components\Section::view()): a card with its heading, its description() under it
    and its fields, stacked or, with `columns()`, in that grid (Section::gridClasses()), each spanning its
    `columnSpan()` (Field::columnSpanClasses()). Inside a contained tab ($bare) it is framed by a plain border, not a
    second raised card. A section whose fields are all `hidden()` is not drawn. With `visibleJs()`/`hiddenJs()` the card
    carries Alpine's `x-show` (HasJsVisibility::xShow()) and `x-cloak` until Alpine has decided. Receives $container,
    $index and what partials/admin/forms/fields holds.
--}}
@php($shownFields = array_values(array_filter($container->fields, fn ($sectionField) => ! $form->isFieldHidden($sectionField, $record, $context))))
@if ($shownFields !== [] || $container->fields === [])
    <div
        class="{{ $bare ? 'rounded-lg border border-zinc-200 dark:border-zinc-700' : $card }} p-5"
        wire:key="{{ $keyPrefix }}-group-{{ $index }}"
        data-test="form-section-{{ Illuminate\Support\Str::slug($container->labelText()) }}"
        @if ($container->xShow() !== null) x-show="{{ $container->xShow() }}" x-cloak @endif
    >
        <flux:heading level="2" @class(['mb-5' => $container->descriptionText() === null])>{{ $container->labelText() }}</flux:heading>
        @if ($container->descriptionText() !== null)
            <flux:text class="mt-1 mb-5" data-test="form-section-description">{{ $container->descriptionText() }}</flux:text>
        @endif
        <div class="{{ $container->gridClasses() }}">
            @foreach ($shownFields as $field)
                @include('hata::partials.admin.forms.field', ['field' => $field, 'shown' => true])
            @endforeach
        </div>
    </div>
@endif
