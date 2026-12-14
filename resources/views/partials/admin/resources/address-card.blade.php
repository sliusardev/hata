{{--
    The Address card of a resource whose `addressPlacement()` is `aside`: in the side column after the Publication and
    language cards, the address (partials/admin/resources/address-field) under the card's heading. Receives $card,
    $readOnly and $address (the card's data); reads nothing.
--}}
<div class="{{ $card }} space-y-4 p-5" data-test="resource-address">
    <flux:heading level="2">{{ __('hata::resources.form.address.title') }}</flux:heading>

    @include('hata::partials.admin.resources.address-field', ['readOnly' => $readOnly, 'address' => $address, 'inCard' => true])
</div>
