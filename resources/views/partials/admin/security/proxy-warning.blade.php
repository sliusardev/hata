{{-- The site takes a proxy's address for every visitor's (a Placeholder of SecurityStatePage). --}}
<flux:callout icon="exclamation-triangle" color="amber" data-test="proxy-warning">
    <flux:callout.heading>{{ __('hata::security.proxy.heading') }}</flux:callout.heading>
    <flux:callout.text>
        {{ __('hata::security.proxy.text', ['address' => request()->ip()]) }}
        <code class="mt-2 block overflow-x-auto rounded bg-black/5 px-2 py-1 font-mono text-xs whitespace-nowrap dark:bg-white/10">$middleware-&gt;trustProxies(at: ['{{ request()->ip() }}']);</code>
    </flux:callout.text>
</flux:callout>
