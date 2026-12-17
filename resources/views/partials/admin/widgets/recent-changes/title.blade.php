{{-- Recent changes (Hata\Widgets\RecentChangesWidget): a record's title after its type's icon. --}}
<span class="flex min-w-0 items-center gap-3">
    <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-500 dark:bg-zinc-700/60 dark:text-zinc-400" data-test="recent-change-type-icon">
        <flux:icon :icon="$record->type()->navigationIcon()" variant="outline" class="size-4" />
    </span>
    <span class="truncate">{{ $record->title }}</span>
</span>
