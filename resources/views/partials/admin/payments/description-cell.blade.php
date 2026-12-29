{{--
    The payments list's first column (PaymentResource::table()): what it is for; below md, where the state and the date have
    no columns, they stand under it. Receives $record.
--}}
<span class="block min-w-0">
    <span class="block max-w-40 truncate sm:max-w-xs xl:max-w-md" title="{{ $record->description }}">{{ $record->description }}</span>
    <span class="mt-1 block space-y-1 font-normal md:hidden">
        @include('hata::partials.admin.payments.state-badges')
        <span class="block text-xs text-zinc-500 dark:text-zinc-400">@include('hata::partials.admin.inbox.time-cell')</span>
    </span>
</span>
