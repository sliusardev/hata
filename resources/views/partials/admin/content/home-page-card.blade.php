{{--
    The home page's card on a page's form (Hata\Content\Cards\HomePageCard), above the main column: the page is the
    site's home page in its language, and stays out of the trash until another home page is chosen. Reads nothing.
--}}
<div class="flex items-start gap-3" data-test="home-page-card">
    <flux:badge size="sm" color="sky" icon="home" class="shrink-0" data-test="home-page-badge">{{ __('hata::content.list.home_page') }}</flux:badge>
    <flux:text class="text-sm">{{ __('hata::content.form.home_locked') }}</flux:text>
</div>
