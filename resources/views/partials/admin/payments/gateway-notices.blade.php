{{-- Where the service's notices go, for a cabinet that wants it typed in (a Placeholder of PaymentGatewayResource). Receives $record. --}}
@php($url = \Hata\Payments\PaymentAddresses::notify($record))
<div class="space-y-2" data-test="gateway-notices">
    <div class="flex flex-wrap gap-2 sm:flex-nowrap">
        <flux:input readonly :value="$url" :aria-label="__('hata::payments.gateways.notices')" class="min-w-0 flex-1" x-on:focus="$event.target.select()" />
        <x-hata::admin.copy-button :text="$url" :label="__('hata::common.copy.action')" size="base" />
    </div>
    <flux:text size="sm">{{ __('hata::payments.gateways.notices_hint') }}</flux:text>
</div>
