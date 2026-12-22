{{-- How often a redirect was used (a Placeholder of RedirectResource). Receives $record. --}}
<dl class="space-y-3 text-sm" data-test="redirect-usage">
    <div class="flex items-baseline justify-between gap-4">
        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('hata::redirects.columns.hits') }}</dt>
        <dd class="font-medium text-zinc-900 tabular-nums dark:text-white">{{ $record->hits }}</dd>
    </div>
    <div class="flex items-baseline justify-between gap-4">
        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('hata::redirects.columns.last_hit_at') }}</dt>
        <dd class="text-zinc-900 dark:text-white">@include('hata::partials.admin.redirects.last-hit-cell')</dd>
    </div>
</dl>
