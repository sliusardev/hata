{{--
    What @hataConsent prints: a button that opens the banner again, so a visitor can change their mind; nothing on a page that
    does not ask. $class adds the caller's own classes to its stable one.
--}}
@if (app(Hata\Analytics\SiteAnalytics::class)->asks())
    <button type="button" data-hata-consent class="{{ trim('hata-consent-link '.($class ?? '')) }}">{{ __('hata::analytics.link') }}</button>
@endif
