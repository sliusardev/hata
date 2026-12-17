{{-- Recent changes (Hata\Widgets\RecentChangesWidget): when the record was edited, in the admin's timezone. --}}
@php($edited = $record->updated_at?->copy()->tz(config('hata.panel.timezone')))
<time class="text-zinc-500 dark:text-zinc-400" datetime="{{ $edited?->toIso8601String() }}" title="{{ $edited?->isoFormat('LLL') }}">{{ $edited?->diffForHumans() }}</time>
