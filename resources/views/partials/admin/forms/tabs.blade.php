{{--
    One `Tabs` of a form (Hata\Forms\Components\Tabs), drawn by partials/admin/forms/fields where the layout holds it:
    the tab bar (<x-hata::admin.tabs>) and one panel per tab, each drawing the tab's fields, sections and further tabs
    through forms/fields. Every panel is in the DOM (`x-show`), so `wire:model` keeps every value for the one Save;
    switching is the Alpine component `formTabs` (resources/js/form-tabs.js), no request. On the page's first render
    the server opens the tab of `?<queryKey>=` when it names one, else the active one (so nothing flashes before
    Alpine starts). On a Livewire update (a failed save, a repeater row, a media pick) the open tab is the browser's
    alone: the server draws no panel hidden and no item current, and Livewire's morph clones the Alpine state into the
    new markup (`x-show` and `x-bind:data-current` evaluated against `open`), so the open tab, and only it, stays shown
    and current. After a failed save each tab carries its error count
    (`data-tab-errors`, Form::tabErrors(), nested tabs counted into their outer one), and `formTabs` opens the first
    marked tab on `record-form-invalid` before `adminForm` scrolls to the error.

    Receives $tabs, $key (its wire:key), $path (the ids of the tabs it sits in) and what forms/fields receives.
--}}
@php
    $tabErrors ??= $form->tabErrors($this->getErrorBag());
    $ids = $tabs->ids();
    $active = $tabs->activeId();
    // An update request's query string is not the page's, and the browser holds the open tab by then.
    $firstRender = ! Livewire\Livewire::isLivewireRequest();
    $wanted = $firstRender && $tabs->queryKey !== null ? request()->query($tabs->queryKey) : null;
    $open = ! $firstRender ? null : (is_string($wanted) && in_array($wanted, $ids, true) ? $wanted : $active);
    $items = [];
    $panels = [];

    foreach ($tabs->tabs as $index => $tab) {
        $id = $ids[$index];
        $tabPath = [...$path, $id];
        $errorCount = $tabErrors[implode('.', $tabPath)] ?? 0;
        $items[] = ['id' => $id, 'label' => $tab->labelText(), 'icon' => $tab->icon, 'badge' => $tab->getBadge(), 'badgeColor' => $tab->badgeColor, 'errors' => $errorCount, ...($firstRender ? ['current' => $id === $open] : [])];
        $panels[] = ['id' => $id, 'path' => $tabPath, 'errors' => $errorCount, 'groups' => Hata\Forms\Form::groupsOf($tab->components)];
    }

    $config = ['ids' => $ids, 'active' => $active, 'queryKey' => $tabs->queryKey];
    $contained = $tabs->isContained;
    $vertical = $tabs->isVertical;
    // Tabs inside a contained tab are framed by a plain border, not a second raised card.
    $frame = ($bare ?? false) ? 'rounded-lg border border-zinc-200 dark:border-zinc-700' : $card;
@endphp
<div
    x-data="formTabs({{ Illuminate\Support\Js::from($config) }})"
    x-on:record-form-invalid.window="openFirstError()"
    wire:key="{{ $key }}"
    data-test="form-tabs-{{ $ids[0] }}"
    @if ($contained) data-tabs-contained @endif
    @class([
        'flex gap-6 max-md:flex-col md:items-start' => $vertical,
        $frame.' overflow-hidden' => $contained && ! $vertical,
        'space-y-6' => ! $contained && ! $vertical,
    ])
>
    <x-hata::admin.tabs :items="$items" :vertical="$vertical" :label="$tabs->labelText() ?? __('hata::forms.tabs.label')" name="form-tab" @class(['px-2' => $contained && ! $vertical]) />

    <div x-ref="panels" @class(['min-w-0 flex-1' => $vertical, $frame => $contained && $vertical])>
        @foreach ($panels as $panel)
            <div
                data-tab-panel="{{ $panel['id'] }}"
                data-tab-errors="{{ $panel['errors'] }}"
                data-tab-id="{{ $panel['id'] }}"
                x-show="open === {{ Illuminate\Support\Js::from($panel['id']) }}"
                @if ($firstRender && $panel['id'] !== $open) style="display: none;" @endif
                wire:key="{{ $key }}-panel-{{ $panel['id'] }}"
                @class(['space-y-6', 'p-5' => $contained])
            >
                @include('hata::partials.admin.forms.fields', ['groups' => $panel['groups'], 'path' => $panel['path'], 'bare' => $contained, 'keyPrefix' => $key.'-'.$panel['id']])
            </div>
        @endforeach
    </div>
</div>
