{{--
    The roles list's first column (RoleResource::table(), a ViewColumn): the role's display name (a system role's
    translated name, a custom role's label) and a "System" badge. The list links it to the role's page when the actor may
    view it. Receives $record and $context.
--}}
<span class="flex items-center gap-2 font-medium text-zinc-800 dark:text-white">
    <span data-test="role-name-{{ $record->getKey() }}">{{ $record->displayName() }}</span>
    @if ($record->is_system)
        <flux:badge size="sm" color="zinc">{{ __('hata::roles.system') }}</flux:badge>
    @endif
</span>
