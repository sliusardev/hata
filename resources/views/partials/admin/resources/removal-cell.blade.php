{{--
    The `removal` column of a resource's Trash tab: the day the record is deleted for good (when it was trashed plus
    `hata.content.trash_days`), in the site's display timezone. Receives $record; reads nothing.
--}}
@php
    $trashedAt = $record->getAttribute($record->getDeletedAtColumn());
@endphp
@if ($trashedAt instanceof \DateTimeInterface)
    <span class="text-zinc-500 tabular-nums dark:text-zinc-400" data-test="removal-{{ $record->getKey() }}">{{ __('hata::resources.trash.removed_on', ['date' => \Illuminate\Support\Facades\Date::instance($trashedAt)->addDays((int) config('hata.content.trash_days'))->tz(config('hata.panel.timezone'))->isoFormat('LL')]) }}</span>
@endif
