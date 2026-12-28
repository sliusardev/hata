{{--
    Site settings → Access (a Placeholder of AccessSettingsPage, shown by its visibleJs() while sign-up is open and new
    users do not confirm their email).
--}}
<flux:callout icon="exclamation-triangle" color="amber" :heading="__('hata::site_settings.access.unconfirmed_warning')" data-test="open-sign-up-warning" />
