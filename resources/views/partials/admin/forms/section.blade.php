{{--
    A Section of a form (Hata\Forms\Components\Section::view()): a card with its heading, its description() under it
    and its fields, stacked or, with `columns()`, in that grid (Section::gridClasses()), each spanning its
    `columnSpan()` (Field::columnSpanClasses()). Inside a contained tab ($bare) it is framed by a plain border, not a
    second raised card. A section whose fields are all `hidden()` is not drawn. With `visibleJs()`/`hiddenJs()` the card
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
        $sectionTest = 'form-section-'.Illuminate\Support\Str::slug($container->labelText());
        $sectionClass = ($bare ? 'rounded-lg border border-zinc-200 dark:border-zinc-700' : $card).' p-5';
        // a folded card holding an error is drawn open (a new wire:key, so the browser's open state is drawn again)
        $statePath = $form->getStatePath();
        $sectionErrored = $container->isCollapsible && collect($errors->keys())->contains(fn (string $errorKey): bool => collect($container->fields)->contains(fn ($sectionField): bool => $errorKey === $statePath.'.'.$sectionField->name || str_starts_with($errorKey, $statePath.'.'.$sectionField->name.'.')));
    @endphp
    @if ($container->isCollapsible)
        <x-hata::admin.collapsible-card
            :heading="$container->labelText()"
            :description="$container->descriptionText()"
            collapsible
            :collapsed="$container->isCollapsed"
            :store-key="$container->persistsCollapsed ? $this->collapseStoreKey($container->collapseKey()) : null"
            :errored="$sectionErrored"
            :class="$sectionClass"
            wire:key="{{ $keyPrefix }}-group-{{ $index }}{{ $sectionErrored ? '-errored' : '' }}"
            :data-test="$sectionTest"
            :x-show="$container->xShow()"
            :x-cloak="$container->xShow() !== null"
        >
            <div class="{{ $container->gridClasses() }}">
                @foreach ($shownFields as $field)
                    @include('hata::partials.admin.forms.field', ['field' => $field, 'shown' => true])
                @endforeach
            </div>
        </x-hata::admin.collapsible-card>
    @else
        <div
            class="{{ $sectionClass }}"
            wire:key="{{ $keyPrefix }}-group-{{ $index }}"
            data-test="{{ $sectionTest }}"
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
@endif
