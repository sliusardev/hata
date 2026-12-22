{{--
    The messages list's first column (FormMessageResource::table()): who wrote, the first field that was filled in; a new
    message is bold with a dot. Below md, where the contact has no column, it stands under the name. Receives $record.
--}}
@php
    $isNew = $record->status === \Hata\Enums\MessageStatus::New;
    $sender = $record->senderName() ?? __('hata::inbox.messages.no_sender');
    $contact = \Hata\Inbox\Contacts::of($record);
@endphp
<span class="flex min-w-0 items-center gap-2.5">
    @if ($isNew)
        <span class="size-2 shrink-0 rounded-full bg-accent" data-test="message-new-{{ $record->id }}"><span class="sr-only">{{ $record->status->label() }}</span></span>
    @endif
    <span class="min-w-0">
        <span @class(['block truncate', 'font-semibold text-zinc-900 dark:text-white' => $isNew, 'font-normal text-zinc-600 dark:text-zinc-300' => ! $isNew])>{{ $sender }}</span>
        @if ($contact !== null && $contact !== $sender)
            <span class="block truncate text-xs font-normal text-zinc-500 md:hidden dark:text-zinc-400">{{ $contact }}</span>
        @endif
    </span>
</span>
