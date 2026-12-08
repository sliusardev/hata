<?php

use Hata\Actions\Roles\DeleteRole;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Role;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('hata::layouts.app')] #[Title('hata::roles.index.title')] class extends Component {
    #[Locked]
    public ?int $deletingRoleId = null;

    public bool $showDeleteModal = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Role::class);
    }

    /**
     * @return Collection<int, Role>
     */
    #[Computed]
    public function roles(): Collection
    {
        return Role::query()
            ->withCount(['users', 'permissions'])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();
    }

    /**
     * Custom roles can be deleted. Roles in use still open the dialog, which explains why not.
     */
    public function canDelete(Role $role): bool
    {
        return Auth::user()->can('delete', $role) && ! $role->is_system;
    }

    #[Computed]
    public function deletingRole(): ?Role
    {
        return $this->deletingRoleId ? Role::withCount('users')->find($this->deletingRoleId) : null;
    }

    public function confirmDelete(int $roleId): void
    {
        $role = Role::findOrFail($roleId);

        $this->authorize('delete', $role);

        $this->deletingRoleId = $role->id;
        $this->showDeleteModal = true;
    }

    public function deleteRole(DeleteRole $deleteRole): void
    {
        $role = Role::findOrFail($this->deletingRoleId);

        $this->authorize('delete', $role);

        try {
            $deleteRole->handle(Auth::user(), $role);

            Flux::toast(variant: 'success', text: __('hata::roles.messages.deleted'));
        } catch (ProtectedActionException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());
        }

        $this->showDeleteModal = false;
        $this->deletingRoleId = null;
        unset($this->roles);
    }
}; ?>

<x-hata::admin.content section="roles" class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('hata::roles.index.title') }}</flux:heading>
            <flux:subheading>{{ __('hata::roles.index.description') }}</flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-hata::admin.content-width-toggle />
            @can('create', Hata\Models\Role::class)
                <flux:button variant="primary" icon="plus" :href="route('admin.roles.create')" wire:navigate>
                    {{ __('hata::roles.index.create') }}
                </flux:button>
            @endcan
        </div>
    </div>

    @if ($this->roles->isEmpty())
        <x-hata::admin.empty-state icon="shield-check" :heading="__('hata::roles.index.empty.title')" :description="__('hata::roles.index.empty.description')" />
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('hata::roles.index.columns.name') }}</flux:table.column>
                <flux:table.column class="max-md:hidden">{{ __('hata::roles.index.columns.technical_name') }}</flux:table.column>
                <flux:table.column align="end">{{ __('hata::roles.index.columns.users') }}</flux:table.column>
                <flux:table.column align="end" class="max-sm:hidden">{{ __('hata::roles.index.columns.permissions') }}</flux:table.column>
                <flux:table.column align="end"><span class="sr-only">{{ __('hata::roles.index.columns.actions') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->roles as $role)
                    <flux:table.row :key="$role->id">
                        <flux:table.cell>
                            <div class="flex items-center gap-2 font-medium text-zinc-800 dark:text-white">
                                @can('view', $role)
                                    <a href="{{ route('admin.roles.edit', $role) }}" wire:navigate class="hover:underline" data-test="edit-role-link-{{ $role->id }}">{{ $role->displayName() }}</a>
                                @else
                                    <span>{{ $role->displayName() }}</span>
                                @endcan
                                @if ($role->is_system)
                                    <flux:badge size="sm" color="zinc">{{ __('hata::roles.system') }}</flux:badge>
                                @endif
                            </div>
                        </flux:table.cell>
                        <flux:table.cell class="max-md:hidden"><code class="text-xs">{{ $role->name }}</code></flux:table.cell>
                        <flux:table.cell align="end">{{ $role->users_count }}</flux:table.cell>
                        <flux:table.cell align="end" class="max-sm:hidden">
                            {{ $role->isSuperAdmin() ? __('hata::roles.all_permissions') : $role->permissions_count }}
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <x-hata::admin.row-actions data-test="role-actions-{{ $role->id }}">
                                @can('view', $role)
                                    @if (auth()->user()->can('update', $role) && ! $role->isSuperAdmin())
                                        <flux:menu.item icon="pencil-square" :href="route('admin.roles.edit', $role)" wire:navigate>{{ __('hata::common.actions.edit') }}</flux:menu.item>
                                    @else
                                        <flux:menu.item icon="eye" :href="route('admin.roles.edit', $role)" wire:navigate>{{ __('hata::common.actions.view') }}</flux:menu.item>
                                    @endif
                                @endcan
                                @if ($this->canDelete($role))
                                    <flux:menu.item variant="danger" icon="trash" wire:click="confirmDelete({{ $role->id }})" data-test="delete-role-{{ $role->id }}">{{ __('hata::common.actions.delete') }}</flux:menu.item>
                                @endif
                            </x-hata::admin.row-actions>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    @php($deletingRole = $this->deletingRole)
    <x-hata::confirm-modal
        wire:model.self="showDeleteModal"
        :heading="__('hata::roles.delete.title')"
        :confirm-label="__('hata::roles.delete.submit')"
        confirm-action="deleteRole"
        :confirmable="($deletingRole?->users_count ?? 0) === 0"
    >
        @if (($deletingRole?->users_count ?? 0) > 0)
            {{ __('hata::roles.delete.in_use', ['name' => $deletingRole->displayName(), 'users' => trans_choice('hata::users.count', $deletingRole->users_count)]) }}
        @else
            {{ __('hata::roles.delete.confirm', ['name' => $deletingRole?->displayName()]) }}
        @endif
    </x-hata::confirm-modal>
</x-hata::admin.content>
