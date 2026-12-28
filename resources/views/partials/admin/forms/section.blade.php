{{--
    A Section of a form (Hata\Forms\Components\Section::view()): a card with its heading, its description() under it
    and its fields, stacked or, with `columns()`, in that grid (Section::gridClasses()), each spanning its
    `columnSpan()` (Field::columnSpanClasses()). Inside a contained tab ($bare) it is framed by a plain border, not a
    second raised card. A section whose fields are all `hidden()` is not drawn. Always drawn by
    <x-hata::admin.collapsible-card>, so `collapsible()` changes nothing but the fold: its heading becomes a button that
    folds the card, `collapsed()` starts it folded, `persistCollapsed()` keeps the state in the browser, and it opens
    while it holds a validation error. With `visibleJs()`/`hiddenJs()` the card carries Alpine's `x-show`
    (HasJsVisibility::xShow()) and `x-cloak` until Alpine has decided. With `icon()` a Flux icon stands before the
    heading. An `inModal()` section is drawn here with $inModal (by partials/admin/resources/side-modal): no frame and
    no folding, its heading the flyout's. Receives $container, $index and what partials/admin/forms/fields holds.
--}}
@php
    $inModal ??= false;
    $shownFields = array_values(array_filter($container->fields, fn ($sectionField) => ! $sectionField instanceof Hata\Forms\Components\Hidden && ! $form->isFieldHidden($sectionField, $record, $context)));
@endphp
@if ($shownFields !== [] || $container->fields === [])
    @php
        $statePath = $form->getStatePath();
        // the card's error keys (its fields' `data.<name>`, nested ones too, and a relationship Repeater's `children.<name>`): a folded card holding one opens
        $sectionFolds = $container->isCollapsible && ! $inModal;
        $sectionErrors = $sectionFolds
            ? array_values(array_filter($errors->keys(), fn (string $errorKey): bool => collect($container->fields)->contains(fn ($sectionField): bool => collect([$statePath, 'children'])->contains(fn (string $errorRoot): bool => $errorKey === $errorRoot.'.'.$sectionField->name || str_starts_with($errorKey, $errorRoot.'.'.$sectionField->name.'.')))))
            : [];
    @endphp
    <x-hata::admin.collapsible-card
        :heading="$container->labelText()"
        :icon="$container->icon"
        :description="$container->descriptionText()"
        :collapsible="$sectionFolds"
        :collapsed="$container->isCollapsed"
        :store-key="$sectionFolds && $container->persistsCollapsed ? $this->collapseStoreKey($container->collapseKey($keyPrefix.'-'.$index)) : null"
        :error-keys="$sectionErrors"
        :class="$inModal ? null : ($bare ? 'rounded-lg border border-zinc-200 dark:border-zinc-700' : $card).' p-5'"
        wire:key="{{ $keyPrefix }}-group-{{ $index }}"
        :data-test="'form-section-'.Illuminate\Support\Str::slug($container->labelText())"
        :x-show="$container->xShow($form->getStatePath())"
        :x-cloak="$container->xShow($form->getStatePath()) !== null"
    >
        <div class="{{ $container->gridClasses() }}">
            @foreach ($shownFields as $field)
                @include('hata::partials.admin.forms.field', ['field' => $field, 'shown' => true])
            @endforeach
        </div>
    </x-hata::admin.collapsible-card>
@endif
