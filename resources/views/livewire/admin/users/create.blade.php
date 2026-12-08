<?php

use Hata\Actions\Users\CreateUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Exceptions\FormCardFailed;
use Hata\Livewire\Admin\Concerns\HasFormExtensions;
use Hata\Livewire\Forms\UserForm;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Models\Role;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Support\Toast;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('hata::layouts.app')] #[Title('hata::users.create.title')] class extends Component {
    use HasFormExtensions;

    public UserForm $form;

    public function mount(): void
    {
        $this->authorize('create', Hata::userModel());

        $this->form->locale = app(\Hata\Support\Localization\ContentLocales::class)->interfaceDefault();
        $this->mountExtensions(null);
    }

    protected function formContext(): FormContext
    {
        return new FormContext('users', null, Auth::user(), true);
    }

    /**
     * @return list<array{role: Role, assignable: bool}>
     */
    #[Computed]
    public function roleOptions(): array
    {
        return Role::with('permissions')->orderByDesc('is_system')->orderBy('name')->get()
            ->map(fn (Role $role): array => ['role' => $role, 'assignable' => Auth::user()->can('assign', $role)])
            ->values()
            ->all();
    }

    public function save(CreateUser $createUser): void
    {
        $this->authorize('create', Hata::userModel());

        $data = $this->validateWithCards(fn () => $this->form->validateForCreate());

        if ($data === null) {
            return;
        }

        try {
            $createUser->handle(Auth::user(), $data, alsoSave: fn (HataUser $saved) => $this->saveExtensions($saved));
        } catch (FormCardFailed $failure) {
            $this->showCardFailure($failure);

            return;
        } catch (ProtectedActionException $exception) {
            $this->addError('form.roles', $exception->getMessage());

            return;
        }

        Toast::success(__('hata::users.messages.created'));

        $this->redirectRoute('admin.users.index', navigate: true);
    }
}; ?>

<x-hata::admin.content section="users" natural="2xl" class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <flux:button variant="ghost" size="sm" icon="arrow-left" :href="route('admin.users.index')" wire:navigate class="-ms-2 mb-2">
                {{ __('hata::users.index.title') }}
            </flux:button>
            <flux:heading size="xl" level="1">{{ __('hata::users.create.title') }}</flux:heading>
            <flux:subheading>{{ __('hata::users.create.description') }}</flux:subheading>
        </div>

        <x-hata::admin.content-width-toggle />
    </div>

    <form wire:submit="save" class="space-y-6">
        @include('hata::partials.admin.user-form', [
            'mode' => 'create',
            'roleOptions' => $this->roleOptions,
            'rolesLocked' => false,
            'editedUser' => null,
        ])

        <div class="flex justify-end gap-3">
            <flux:button variant="ghost" :href="route('admin.users.index')" wire:navigate>{{ __('hata::common.actions.cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="save-user-button">{{ __('hata::users.create.submit') }}</flux:button>
        </div>
    </form>
</x-hata::admin.content>
