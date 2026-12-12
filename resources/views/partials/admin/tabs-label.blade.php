{{-- The text of an item of <x-hata::admin.tabs>: its label and, when its `errors` count is above zero, a red mark with the count read out. --}}
<span class="inline-flex items-center gap-2">
    <span>{{ $item['label'] }}</span>
    @if (($item['errors'] ?? 0) > 0)
        <span class="inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[11px] leading-none font-semibold text-white dark:bg-red-600" data-tab-error-mark>
            <span aria-hidden="true">{{ $item['errors'] }}</span>
            <span class="sr-only">{{ trans_choice('hata::forms.tabs.errors', $item['errors']) }}</span>
        </span>
    @endif
</span>
