{{--
    The cards of one column of a form (Hata\Forms\Form), or of a list of components inside a container, drawn inside a
    component that uses InteractsWithForm: the groups of Hata\Forms\Schema::groups(). A container (a Section, Tabs,
    any Hata\Forms\Components\Contracts\Container) is drawn through its own view (`Container::view()`) with
    $container and $index; the fields between containers share a card without a heading (none of its own in a
    contained tab, $bare), each drawn by partials/admin/forms/field. A `hidden()` field (or one `visible()` refuses) is
    not drawn, and a card left without a field is not drawn at all.

    Receives $form and $column ('main' or 'side'); the form's page may also pass $groups, $images, $locale, $record,
    $context and $card (the cards' frame), which are otherwise read from the component. A container's view that draws
    a list of components includes this view again with $groups, $path (the ids of the tabs they sit in), $keyPrefix
    (their wire:keys) and $bare. `$afterField` (optional: `['name' => …, 'view' => …, 'data' => [...]]`) draws a view
    right after the field of that name (a resource's address under its title).
--}}
@php
    $groups ??= $form->groups($column);
    $images ??= $this->editorImages;
    $locale ??= $this->formLocale();
    $record ??= null;
    $context ??= null;
    $card ??= 'rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40';
    $keyPrefix ??= 'form-'.$column;
    $path ??= [];
    $bare ??= false;
    $afterField ??= null;
    $optionLabel = $form->optionLabels();
@endphp
@foreach ($groups as $group)
    @if ($group['container'] !== null)
        @include($group['container']->view(), ['container' => $group['container'], 'index' => $loop->index])
        @continue
    @endif
    {{-- the fields between containers share a card (none of its own inside a contained tab); a hidden() field is not drawn, and a card left with none is not drawn either --}}
    @php($shownFields = array_values(array_filter($group['fields'], fn ($groupField) => ! $groupField instanceof Hata\Forms\Components\Hidden && ! $form->isFieldHidden($groupField, $record, $context))))
    @continue($shownFields === [])
    <div
        @class([$card.' p-5' => ! $bare])
        wire:key="{{ $keyPrefix }}-group-{{ $loop->index }}"
    >
        <div class="space-y-6">
            @foreach ($shownFields as $field)
                @include('hata::partials.admin.forms.field', ['field' => $field, 'shown' => true])
            @endforeach
        </div>
    </div>
@endforeach
