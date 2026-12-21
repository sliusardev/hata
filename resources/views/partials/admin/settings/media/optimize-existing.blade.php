{{--
    Site settings → Media (a Placeholder of MediaSettingsPage, for users with media.edit, shown while optimization is
    on in the form): the "Existing images" card, from the saved settings (`optimizationCard`): the run in progress, or
    how many images don't match and the estimated saving, with a link to the optimize page.
--}}
@php($card = $this->optimizationCard)
<flux:callout icon="arrow-path" data-test="optimize-existing-card">
    <flux:callout.heading>{{ __('hata::site_settings.media.existing_heading') }}</flux:callout.heading>
    <flux:callout.text>
        @if (! $card['enabled'])
            <span data-test="optimize-existing-unsaved">{{ __('hata::site_settings.media.existing_save_first') }}</span>
        @elseif ($card['run'] !== null)
            <span data-test="optimize-existing-progress">{{ __("hata::media.optimize.status.{$card['run']->status}") }}: {{ trans_choice('hata::media.batch.progress', $card['run']->total, ['processed' => $card['run']->processed(), 'total' => $card['run']->total]) }}</span>
        @elseif ($card['count'] > 0)
            <span><span data-test="optimize-existing-count">{{ $card['count'] }}</span> {{ trans_choice('hata::site_settings.media.existing_candidates', $card['count']) }}</span>
            <span data-test="optimize-existing-saving">{{ __('hata::site_settings.media.existing_saving', ['size' => $card['saving']]) }}</span>
        @else
            {{ __('hata::site_settings.media.existing_none') }}
        @endif
    </flux:callout.text>
    @if ($card['enabled'] && Route::has('admin.pages.media-optimize'))
        <x-slot name="actions">
            <flux:button size="sm" :href="route('admin.pages.media-optimize')" wire:navigate>{{ __('hata::site_settings.media.existing_button') }}</flux:button>
        </x-slot>
    @endif
</flux:callout>
