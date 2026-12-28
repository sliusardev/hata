{{--
    Where a message came from (a Placeholder in the side column of FormMessageResource): its state, record, form, number, time,
    page, browser and shortened IP address. The page and the browser are what the visitor's browser said: printed escaped.
    Receives $record.
--}}
@php
    $timezone = config('hata.panel.timezone');
    $pageHref = $record->page_url === null ? null : \Hata\Inbox\Contacts::href($record->page_url);
    $rows = array_filter([
        'form' => $record->form?->name,
        'number' => '#'.$record->number,
        'created_at' => $record->created_at?->copy()->tz($timezone)->isoFormat('LL, LT'),
        'read_at' => $record->read_at?->copy()->tz($timezone)->isoFormat('LL, LT'),
        'page_url' => $record->page_url,
        'locale' => $record->locale === null ? null : app(\Hata\Support\Localization\ContentLocales::class)->language($record->locale)->name,
        'user_agent' => $record->user_agent,
        'ip' => $record->ip,
    ], fn (?string $text): bool => $text !== null);
@endphp
<div class="space-y-4">
    <flux:badge size="sm" :color="$record->status->color()" data-test="message-status">{{ $record->status->label() }}</flux:badge>
    <dl class="space-y-3" data-test="message-details">
        @if ($record->subject_id !== null)
            <div>
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('hata::inbox.messages.details.subject') }}</dt>
                <dd class="text-sm">@include('hata::partials.admin.inbox.subject-cell')</dd>
            </div>
        @endif
        @foreach ($rows as $row => $text)
            <div>
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('hata::inbox.messages.details.'.$row) }}</dt>
                <dd @class(['text-sm text-zinc-900 dark:text-white', $row === 'page_url' ? 'break-all' : 'break-words'])>@if ($row === 'page_url' && $pageHref !== null)<a href="{{ $pageHref }}" target="_blank" rel="noopener noreferrer nofollow" class="text-accent-content hover:underline">{{ $text }}</a>@else{{ $text }}@endif</dd>
            </div>
        @endforeach
    </dl>
</div>
