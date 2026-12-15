{{--
    One tab's panel inside its Tabs (Hata\Forms\Components\Tab::view(), drawn by partials/admin/forms/tabs): in the DOM
    whether open or not (`x-show`), hidden on the first render unless it is the open one, with its error count, its
    components drawn through partials/admin/forms/fields (in a contained tab without cards of their own, $bare).
    Receives $panel (`id`, `path`, `errors`, `tab`), $tabsKey, $contained, $firstRender, $open and what forms/fields
    holds.
--}}
<div
    data-tab-panel="{{ $panel['id'] }}"
    data-tab-errors="{{ $panel['errors'] }}"
    data-tab-id="{{ $panel['id'] }}"
    x-show="open === {{ Illuminate\Support\Js::from($panel['id']) }}"
    @if ($firstRender && $panel['id'] !== $open) style="display: none;" @endif
    wire:key="{{ $tabsKey }}-panel-{{ $panel['id'] }}"
    @class(['space-y-6', 'p-5' => $contained])
>
    @include('hata::partials.admin.forms.fields', ['groups' => Hata\Forms\Schema::groups($panel['tab']->children()), 'path' => $panel['path'], 'bare' => $contained, 'keyPrefix' => $tabsKey.'-'.$panel['id']])
</div>
