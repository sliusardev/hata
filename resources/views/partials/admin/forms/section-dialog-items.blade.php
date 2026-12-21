{{--
    A form's sections sent to a flyout (`Section::inModal()`) as items of the header's "⋮" menu: those always there
    (`inMenu()`) and, on a phone when the header folds, those that go by the width; `inMenu(false)` has none. The
    buttons' other half (forms/section-dialog-buttons).

    Receives $sections (InteractsWithForm::sectionDialogs()) and optionally $itemShow, a browser condition every item
    keeps besides its section's own.
--}}
@php
    $itemShow ??= null;
@endphp
@foreach ($sections as $sectionDialog)
    @continue($sectionDialog['place'] === 'button')
    <flux:menu.item :class="$sectionDialog['place'] === 'auto' ? 'sm:hidden group-data-expanded/header-actions:hidden' : null" :icon="$sectionDialog['icon'] ?? 'rectangle-stack'" :x-show="$sectionDialog['xShow'] !== null && $itemShow !== null ? '('.$sectionDialog['xShow'].') && '.$itemShow : ($sectionDialog['xShow'] ?? $itemShow)" x-on:click="$flux.modal({{ Illuminate\Support\Js::from('record-side-'.$sectionDialog['name']) }}).show()" data-test="menu-side-section-{{ $sectionDialog['test'] }}">
        {{ $sectionDialog['heading'] }}
    </flux:menu.item>
@endforeach
