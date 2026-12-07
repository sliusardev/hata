@if ($value)
    <flux:icon.check-circle variant="mini" class="text-green-600 dark:text-green-400" aria-hidden="true" />
    <span class="sr-only">{{ __('hata::resources.filters.toggle.yes') }}</span>
@else
    <flux:icon.minus variant="mini" class="text-zinc-300 dark:text-zinc-600" aria-hidden="true" />
    <span class="sr-only">{{ __('hata::resources.filters.toggle.no') }}</span>
@endif
