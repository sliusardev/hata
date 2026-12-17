{{--
    A Section of a form (Hata\Forms\Components\Section::view()): a card with its heading, its description() under it
    and its fields, stacked or, with `columns()`, in that grid (Section::gridClasses()), each spanning its
    `columnSpan()` (Field::columnSpanClasses()). Inside a contained tab ($bare) it is framed by a plain border, not a
    second raised card. A section whose fields are all `hidden()` is not drawn. Drawn by <x-hata::admin.collapsible-card>, folding or not,
    so `collapsible()` changes nothing but the fold. With `visibleJs()`/`hiddenJs()` the card
    carries Alpine's `x-show` (HasJsVisibility::xShow()) and `x-cloak` until Alpine has decided. A `collapsible()` one is
    drawn by <x-hata::admin.collapsible-card> (its heading a button that folds it; `collapsed()` starts it folded,
    `persistCollapsed()` keeps the state in the browser), open while it holds a validation error. Receives $container,
    $index and what partials/admin/forms/fields holds.
--}}
@php
    $shownFields = array_values(array_filter($container->fields, fn ($sectionField) => ! $form->isFieldHidden($sectionField, $record, $context)));
@endphp
@if ($shownFields !== [] || $container->fields === [])
    @php
        $statePath = $form->getStatePath();
        // the card's error keys (its fields' `data.<name>`, nested ones too): a folded card holding one opens
        $sectionErrors = $container->isCollapsible
            ? array_values(array_filter($errors->keys(), fn (string $errorKey): bool => collect($container->fields)->contains(fn ($sectionField): bool => $errorKey === $statePath.'.'.$sectionField->name || str_starts_with($errorKey, $statePath.'.'.$sectionField->name.'.'))))
            : [];
    @endphp
    <x-hata::admin.collapsible-card
        :heading="$container->labelText()"
        :description="$container->descriptionText()"
        :collapsible="$container->isCollapsible"
        :collapsed="$container->isCollapsed"
        :store-key="$container->persistsCollapsed ? $this->collapseStoreKey($container->collapseKey($keyPrefix.'-'.$index)) : null"
        :error-keys="$sectionErrors"
        :class="($bare ? 'rounded-lg border border-zinc-200 dark:border-zinc-700' : $card).' p-5'"
        wire:key="{{ $keyPrefix }}-group-{{ $index }}"
        :data-test="'form-section-'.Illuminate\Support\Str::slug($container->labelText())"
        :x-show="$container->xShow()"
        :x-cloak="$container->xShow() !== null"
    >
        <div class="{{ $container->gridClasses() }}">
            @foreach ($shownFields as $field)
                @include('hata::partials.admin.forms.field', ['field' => $field, 'shown' => true])
            @endforeach
        </div>
    </x-hata::admin.collapsible-card>
@endif
