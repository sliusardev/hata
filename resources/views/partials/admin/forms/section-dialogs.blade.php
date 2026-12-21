{{--
    The flyouts of a form's sections sent there with `Section::inModal()` (partials/admin/resources/side-modal), drawn
    inside the form, so its Save saves them. Shared by the record form and a page's form.

    Receives $sections (InteractsWithForm::sectionDialogs()), $form, $images, $locale, $record, $context and $card.
--}}
@foreach ($sections as $sectionDialog)
    @include('hata::partials.admin.resources.side-modal', ['name' => $sectionDialog['name'], 'view' => 'hata::partials.admin.forms.fields', 'width' => 'md:w-[40rem]', 'data' => ['form' => $form, 'column' => 'modal', 'groups' => [$sectionDialog['group']], 'images' => $images, 'locale' => $locale, 'record' => $record, 'context' => $context, 'card' => $card, 'keyPrefix' => 'form-modal-'.$sectionDialog['name']], 'errorKeys' => $sectionDialog['errorKeys']])
@endforeach
