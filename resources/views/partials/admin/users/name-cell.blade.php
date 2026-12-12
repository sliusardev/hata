{{--
    The users list's first column (UserResource::table(), a ViewColumn): the avatar with the initials, the name, a "You"
    badge on the actor's own row and, below md where the email column is hidden, the email. The list links it to the
    edit page when the actor may edit the user. Receives $record and $context.
--}}
<span class="flex items-center gap-3">
    <flux:avatar size="sm" :name="$record->name" :initials="$record->initials()" />
    <span class="min-w-0">
        <span class="flex items-center gap-2 font-medium text-zinc-800 dark:text-white">
            <span class="truncate" data-test="user-name-{{ $record->getKey() }}">{{ $record->name }}</span>
            @if ($record->is(auth()->user()))
                <flux:badge size="sm" color="zinc" data-test="user-you">{{ __('hata::users.index.you') }}</flux:badge>
            @endif
        </span>
        <span class="block truncate text-xs font-normal text-zinc-500 md:hidden dark:text-zinc-400">{{ $record->email }}</span>
    </span>
</span>
