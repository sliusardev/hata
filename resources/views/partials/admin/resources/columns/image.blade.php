@if ($media && ($thumbUrl = $media->thumbUrl()))
    <img src="{{ $thumbUrl }}" alt="" loading="lazy" decoding="async" class="size-10 shrink-0 rounded-md bg-zinc-100 object-cover dark:bg-zinc-700" />
@else
    <div class="flex size-10 shrink-0 items-center justify-center rounded-md bg-zinc-100 dark:bg-zinc-700" aria-hidden="true">
        <flux:icon.photo variant="micro" class="text-zinc-400" />
    </div>
@endif
