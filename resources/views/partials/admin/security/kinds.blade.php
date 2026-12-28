{{-- Letters by kind. Receives $heading and $kinds (kind => how many). --}}
<div>
    <flux:text class="font-medium">{{ $heading }}</flux:text>
    <dl class="mt-2 divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
        @foreach ($kinds as $kind => $count)
            <div class="flex items-center justify-between gap-4 py-2">
                <dt class="min-w-0 truncate text-zinc-600 dark:text-zinc-300">{{ \Hata\Security\MailPause::label($kind) }}</dt>
                <dd class="font-medium text-zinc-800 tabular-nums dark:text-white">{{ $count }}</dd>
            </div>
        @endforeach
    </dl>
</div>
