@php($widgets = (\Hata\Hata::currentPanel()?->dashboard() ?? \Hata\Hata::dashboard())->for(auth()->user()))

<x-hata::layouts.app :title="__('hata::navigation.dashboard')">
    <x-hata::admin.content section="dashboard" class="flex h-full flex-1 flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <flux:heading size="xl" level="1">{{ __('hata::navigation.dashboard') }}</flux:heading>
                <flux:subheading>{{ __('hata::dashboard.greeting', ['name' => auth()->user()->name]) }}</flux:subheading>
            </div>

            <x-hata::admin.content-width-toggle />
        </div>

        @if ($widgets === [])
            <x-hata::admin.empty-state
                icon="squares-2x2"
                :heading="__('hata::dashboard.empty.heading')"
                :description="__('hata::dashboard.empty.text')"
            />
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-6" data-test="dashboard-grid">
                @foreach ($widgets as $widget)
                    <div class="{{ $widget->cellClass() }}" data-test="dashboard-widget" data-widget="{{ $widget->key }}">
                        <livewire:dynamic-component :is="$widget->component" :key="'widget-'.$widget->key" lazy.bundle />
                    </div>
                @endforeach
            </div>
        @endif
    </x-hata::admin.content>
</x-hata::layouts.app>
