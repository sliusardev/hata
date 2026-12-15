{{--
    The title of a content type's list row (Hata\Content\Columns\EntryTitleColumn): the image's thumbnail (the image
    read with the page), the title, the state on a narrow screen, and the public address of a routable type. Receives
    $record and $context; reads nothing per row.
--}}
@php
    $titleType = $context->type;
    $titleHasImage = $titleType?->supports('image') ?? false;
    $titleThumb = $titleHasImage ? $record->image?->thumbUrl() : null;
    $titleState = ! $context->isTrash() && ($titleType?->supports('publication') ?? false) ? $record->state() : null;
@endphp
<span class="flex min-w-0 items-center gap-3" data-test="entry-row-{{ $record->id }}">
    @if ($titleThumb)
        <img src="{{ $titleThumb }}" alt="" loading="lazy" decoding="async" class="size-10 shrink-0 rounded-md bg-zinc-100 object-cover dark:bg-zinc-700" />
    @elseif ($titleHasImage)
        <span class="flex size-10 shrink-0 items-center justify-center rounded-md bg-zinc-100 dark:bg-zinc-700/60" title="{{ __('hata::content.list.no_image') }}">
            <flux:icon.photo variant="micro" class="text-zinc-300 dark:text-zinc-500" />
        </span>
    @endif
    <span class="min-w-0">
        <span class="flex min-w-0 items-center gap-2">
            <span class="truncate">{{ $record->title }}</span>
            @if ($titleState !== null)
                <flux:badge size="sm" :color="match ($titleState) { Hata\Enums\EntryState::Published => 'green', Hata\Enums\EntryState::Scheduled => 'sky', default => 'zinc' }" class="shrink-0 md:hidden">{{ __('hata::content.list.state.'.strtolower($titleState->name)) }}</flux:badge>
            @endif
        </span>
        @if ($titleType?->publicBase($record->locale) !== null)
            <span class="block truncate text-xs font-normal text-zinc-500 dark:text-zinc-400">{{ $record->url(false) }}</span>
        @endif
    </span>
</span>
