{{--
    The bar over every admin screen while the site's mail is paused, for whoever may resume it (layout-main). It reads the
    site's settings the request has read already: no query of its own.
--}}
@if (app(\Hata\Security\MailPause::class)->isOn() && auth()->user()?->can('security.manage'))
    <flux:callout variant="danger" icon="pause-circle" class="mb-6" data-test="mail-paused-bar">
        <flux:callout.heading>{{ __('hata::security.state.paused') }}</flux:callout.heading>
        <flux:callout.text>
            {{ __('hata::security.bar.text') }}
            @if (Route::has('admin.pages.security-state') && ! request()->routeIs('admin.pages.security-state'))
                <flux:callout.link :href="route('admin.pages.security-state')" wire:navigate>{{ __('hata::security.bar.link') }}</flux:callout.link>
            @endif
        </flux:callout.text>
    </flux:callout>
@endif
