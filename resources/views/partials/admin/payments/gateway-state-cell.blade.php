{{--
    Whether a gateway works (PaymentGatewayResource::table()): on or off, in test mode, and what is wrong with it. Below md,
    where the service has no column, its name too. Receives $record.
--}}
@php
    $providers = app(\Hata\Payments\PaymentProviders::class);
    $installed = $providers->provider($record->type) !== null;
    $readable = rescue(fn (): bool => $record->readSettings() !== null, false, report: false);
@endphp
<span class="flex flex-wrap items-center gap-1.5">
    <flux:badge size="sm" :color="$record->is_active ? 'green' : 'zinc'">{{ __('hata::payments.gateways.'.($record->is_active ? 'on' : 'off')) }}</flux:badge>
    @if ($record->test_mode)
        <flux:badge size="sm" color="amber">{{ __('hata::payments.test_mark') }}</flux:badge>
    @endif
    @if (! $installed)
        <flux:badge size="sm" color="red" icon="exclamation-triangle">{{ __('hata::payments.gateways.not_installed') }}</flux:badge>
    @elseif (! $readable)
        <flux:badge size="sm" color="red" icon="exclamation-triangle">{{ __('hata::payments.gateways.unreadable') }}</flux:badge>
    @endif
    <span class="w-full text-xs text-zinc-500 md:hidden dark:text-zinc-400">{{ $providers->label($record->type) }}</span>
</span>
