{{--
    The Address card of a resource whose `addressPlacement()` is `aside`: in the side column after the Publication and
    language cards, the address (partials/admin/resources/address-field) under the card's heading; collapsible and kept
    folded or open in the browser, open at first (`Resource::collapsibleSideCards()`). Receives $card,
    $readOnly and $address (the card's data), and $inModal: true in the header's flyout (`addressPlacement()` `modal`,
    partials/admin/resources/side-modal), drawn there without its frame or folding; reads nothing.
--}}
@php
    $inModal ??= false;
@endphp
<x-hata::admin.collapsible-card
    :heading="__('hata::resources.form.address.title')"
    :spacing="4"
    :collapsible="! $inModal && $this->resource->collapsibleSideCards()"
    :store-key="$this->collapseStoreKey('address')"
    :error-keys="array_values(array_filter($errors->keys(), fn (string $errorKey): bool => str_starts_with($errorKey, 'address.')))"
    :class="$inModal ? null : $card.' p-5'"
    wire:key="resource-address"
    data-test="resource-address"
>
    @include('hata::partials.admin.resources.address-field', ['readOnly' => $readOnly, 'address' => $address, 'inCard' => true])
</x-hata::admin.collapsible-card>
