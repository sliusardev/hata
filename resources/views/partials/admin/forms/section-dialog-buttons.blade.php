{{--
    The header buttons of a form's sections sent to a flyout (`Section::inModal()`), each opening its own with no
    request: one always in the header's "⋮" menu (`inMenu()`) has none, and one that goes by the width hides on a phone
    when the header folds (its item, forms/section-dialog-items, shows there instead). Shared by the record form's
    header and the page header (<x-hata::admin.page-header>) of a page with a form.

    Receives $sections (InteractsWithForm::sectionDialogs()).
--}}
@foreach ($sections as $sectionDialog)
    @continue($sectionDialog['place'] === 'menu')
    <flux:modal.trigger :name="'record-side-'.$sectionDialog['name']" :x-show="$sectionDialog['xShow']" :class="$sectionDialog['place'] === 'auto' ? 'max-sm:group-data-collapsed/header-actions:hidden' : null">
        <flux:button variant="outline" :icon="$sectionDialog['icon']" aria-haspopup="dialog" :title="__('hata::resources.form.side_modal.open', ['card' => $sectionDialog['heading']])" data-test="side-button-section-{{ $sectionDialog['test'] }}">
            <span class="block max-w-48 truncate">{{ $sectionDialog['heading'] }}</span>
        </flux:button>
    </flux:modal.trigger>
@endforeach
