{{--
    The account's Appearance page (Hata\Livewire\Account\AppearancePage): the shared page header and one card with
    the light, dark and system choice, kept in the browser ($flux.appearance).
--}}
<x-hata::admin.content :width="$this->contentWidth($this->naturalContentWidth())" class="space-y-6" data-test="page-{{ $this->key() }}">
    <x-hata::admin.page-header :heading="$this->title()" :description="__('hata::settings.appearance.description')" />

    <section class="rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40" data-test="appearance-choice">
        <flux:radio.group x-data variant="segmented" x-model="$flux.appearance">
            <flux:radio value="light" icon="sun">{{ __('hata::settings.appearance.light') }}</flux:radio>
            <flux:radio value="dark" icon="moon">{{ __('hata::settings.appearance.dark') }}</flux:radio>
            <flux:radio value="system" icon="computer-desktop">{{ __('hata::settings.appearance.system') }}</flux:radio>
        </flux:radio.group>
    </section>
</x-hata::admin.content>
