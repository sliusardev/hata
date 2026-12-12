<div class="flex items-start max-md:flex-col">
    <div class="me-10 w-full pb-4 md:w-[220px]">
        <x-hata::admin.tabs
            vertical
            name="settings-tab"
            :label="__('hata::settings.heading')"
            :items="[
                ['id' => 'profile', 'label' => __('hata::settings.nav.profile'), 'href' => route('profile.edit')],
                ['id' => 'language', 'label' => __('hata::settings.nav.language'), 'href' => route('language.edit')],
                ['id' => 'security', 'label' => __('hata::settings.nav.security'), 'href' => route('security.edit')],
                ['id' => 'appearance', 'label' => __('hata::settings.nav.appearance'), 'href' => route('appearance.edit')],
            ]"
            side-width="md:w-full"
        />
    </div>

    <flux:separator class="md:hidden" />

    <div class="flex-1 self-stretch max-md:pt-6">
        <flux:heading>{{ $heading ?? '' }}</flux:heading>
        <flux:subheading>{{ $subheading ?? '' }}</flux:subheading>

        <div class="mt-5 w-full max-w-lg">
            {{ $slot }}
        </div>
    </div>
</div>
