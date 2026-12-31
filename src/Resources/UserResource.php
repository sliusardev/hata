<?php

namespace Hata\Resources;

use DateTimeInterface;
use Hata\Actions\Action;
use Hata\Actions\Users\SyncUserRoles;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Hata;
use Hata\Models\Role;
use Hata\Security\Impersonation;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Support\Permissions\AccessRules;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Hata\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * The users in the admin: Hata's own (core) resource, at `<admin>/users` (`admin.users.index|create|edit`), with
 * Hata's `users.*` permissions and menu item. A site changes it by subclassing it and naming the subclass in
 * `hata.users.resource` (`parent::form()`, `parent::table()`, `parent::filters()`); the protection rules (decisions
 * 21–31) stay here, so Hata's fixes reach the site's subclass.
 *
 * The model is the site's user model (`Hata::userModel()`, read when asked for). Every write goes through
 * `SaveRecord`/`DeleteRecord` (the actions `CreateUser`, `UpdateUser` and `DeleteUser` wrap them): the roles are
 * saved through `SyncUserRoles` (rules 2–5), and `can()` holds the user rules (`AccessRules`).
 *
 * The list costs a fixed number of queries whatever the number of rows: the page, its count, the roles (eager loaded
 * with the rows) and one count of super admins (`AccessRules::superAdminCount()`, remembered for the request) for the
 * rows' Delete.
 */
class UserResource extends Resource
{
    public function kind(): ResourceKind
    {
        return ResourceKind::Core;
    }

    /**
     * @return class-string<Model>
     */
    public static function getModel(): string
    {
        return Hata::userModel();
    }

    /**
     * Always `users`, whatever a subclass is called: the pages, routes and permissions are Hata's `users`.
     */
    final public function key(): string
    {
        return 'users';
    }

    public function modelLabel(): string
    {
        return (string) __('hata::users.label');
    }

    public function pluralModelLabel(): string
    {
        return (string) __('hata::users.index.title');
    }

    public function navigationIcon(): string
    {
        return 'users';
    }

    public function navigationGroup(): string
    {
        return 'administration';
    }

    public function navigationSort(): int
    {
        return 10;
    }

    /**
     * Every user with the roles and their permissions and the direct permissions (the list's badges, the Edit and
     * Delete rules and the form's roles read them: three queries per page, whatever the number of rows).
     *
     * @return Builder<Model>
     */
    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['roles.permissions', 'permissions']);
    }

    /**
     * @return array{string, 'asc'|'desc'}
     */
    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function recordTitleAttribute(): ?string
    {
        return 'name';
    }

    public function form(): array
    {
        return [
            Section::make('hata::users.form.account')->schema([
                TextInput::make('name')->label('hata::users.form.name')->required(),
                TextInput::make('email')
                    ->label('hata::users.form.email')
                    ->email()
                    ->unique()
                    ->required()
                    ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : Str::lower($state)),
                TextInput::make('password')
                    ->label('hata::users.form.password')
                    ->password()
                    ->revealable()
                    ->confirmed()
                    // read on each validation, after the site's `Password::defaults()` is set
                    ->rules(fn (): array => [Password::default()])
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText('hata::users.form.password_keep'),
                // empty: the site's interface language
                Select::make('locale')
                    ->label('hata::users.form.locale')
                    ->options((array) config('hata.panel.interface_locales'))
                    // a language the admin has not, kept: the user signed up in it on the site (`SignInLanguages`)
                    ->getOptionLabelUsing(fn (mixed $value, ?Model $record): ?string => $value === $record?->getAttribute('locale') ? app(LanguageCatalog::class)->find((string) $value)?->native : null)
                    ->placeholder('hata::users.form.locale_default')
                    ->default(fn (): string => app(ContentLocales::class)->interfaceDefault()),
                // set on create (now); on edit only its state is shown, never written
                Toggle::make('email_verified_at')
                    ->label('hata::users.form.email_verified')
                    ->helperText('hata::users.form.email_verified_description')
                    ->visible(fn (string $operation): bool => $operation === 'create')
                    ->dehydrateStateUsing(fn (mixed $state): mixed => $state ? Date::now() : null),
                Placeholder::make('email_verified_state')
                    ->label('hata::users.form.email_verified')
                    ->content(fn (?Model $record): string => self::verifiedState($record))
                    ->visible(fn (string $operation): bool => $operation === 'edit'),
            ]),
            Section::make('hata::users.form.roles')->schema([
                Placeholder::make('roles_note')->content(
                    fn (?Model $record, ?FormContext $context): string => self::ownProfile($record, $context)
                        ? 'hata::users.form.own_roles_locked'
                        : 'hata::users.form.roles_description',
                ),
                CheckboxList::make('roles')
                    ->label(false)
                    ->relationship('roles', 'name', fn (Builder $query) => $query->orderByDesc('is_system')->orderBy('name'))
                    ->getOptionLabelFromRecordUsing(fn (Model $record): string => $record instanceof Role ? $record->displayName() : (string) $record->getAttribute('name'))
                    // rule 5 (and 2): a role the actor may not assign keeps its state, and says why
                    ->disableOptionWhen(fn (string $value, ?FormContext $context): bool => $context?->actor === null
                        || ! app(AccessRules::class)->canAssignRoleId($context->actor, $value))
                    ->descriptions(fn (?FormContext $context): array => $context?->actor === null ? [] : array_fill_keys(
                        app(AccessRules::class)->unassignableRoleIds($context->actor),
                        'hata::users.form.role_unavailable',
                    ))
                    // rule 4: not your own roles
                    ->disabled(fn (?Model $record, ?FormContext $context): bool => self::ownProfile($record, $context))
                    ->saveRelationshipsUsing(function (Model $record, array $state, ?FormContext $context): void {
                        if (! $record instanceof HataUser || ! $context?->actor instanceof HataUser) {
                            return;
                        }

                        app(SyncUserRoles::class)->handle($context->actor, $record, array_values(array_map(intval(...), $state)));
                    }),
            ]),
        ];
    }

    public function table(): array
    {
        return [
            ViewColumn::make('name')->view('hata::partials.admin.users.name-cell')->label('hata::users.index.columns.user')->sortable(),
            TextColumn::make('email')->label('hata::users.index.columns.email')->sortable()->visibleFrom('md'),
            ViewColumn::make('roles')->view('hata::partials.admin.users.roles-cell')->label('hata::users.index.columns.roles'),
            TextColumn::make('locale')
                ->label('hata::users.index.columns.locale')
                ->formatStateUsing(fn (?string $state): ?string => app(LanguageCatalog::class)->find($state ?? app(ContentLocales::class)->interfaceDefault())?->native)
                ->visibleFrom('lg'),
            TextColumn::make('created_at')->label('hata::users.index.columns.created_at')->date()->sortable()->visibleFrom('lg'),
        ];
    }

    public function recordActions(): array
    {
        return [$this->impersonateAction(), $this->confirmEmailAction()];
    }

    public function getHeaderActions(string $page): array
    {
        return $page === 'edit' ? [$this->impersonateAction()->inMenu(), $this->confirmEmailAction()->inMenu()] : [];
    }

    /**
     * See the site as this user does (`Impersonation`).
     */
    private function impersonateAction(): Action
    {
        return Action::make('impersonate')
            ->label('hata::impersonation.action')
            ->icon('arrow-right-end-on-rectangle')
            ->authorize(fn (HataUser $user, ?Model $record): bool => $record instanceof HataUser && app(Impersonation::class)->allows($user, $record))
            ->requiresConfirmation()
            ->modalHeading(fn (?Model $record): string => (string) __('hata::impersonation.heading', ['name' => (string) $record?->getAttribute('name')]))
            ->modalDescription('hata::impersonation.description')
            ->modalSubmitActionLabel('hata::impersonation.action')
            ->action(function (Model $record, HataUser $user) {
                if ($record instanceof HataUser) {
                    app(Impersonation::class)->start($user, $record);
                }

                return redirect()->route('dashboard');
            });
    }

    /**
     * For a user whom the confirmation letter never reaches.
     */
    private function confirmEmailAction(): Action
    {
        return Action::make('confirmEmail')
            ->label('hata::users.confirm_email.action')
            ->icon('envelope')
            ->authorize(fn (HataUser $user, ?Model $record): bool => $record !== null && $this->can('edit', $user, $record))
            ->visible(fn (?Model $record): bool => $record instanceof HataUser && ! $record->hasConfirmedEmail())
            ->requiresConfirmation()
            ->modalHeading('hata::users.confirm_email.heading')
            ->modalDescription(fn (?Model $record): string => (string) __('hata::users.confirm_email.description', ['email' => (string) $record?->getAttribute('email')]))
            ->modalSubmitActionLabel('hata::users.confirm_email.action')
            ->action(function (Model $record): string {
                if ($record instanceof HataUser) {
                    $record->markEmailAsVerified();
                }

                return (string) __('hata::users.confirm_email.done');
            });
    }

    public function filters(): array
    {
        return [
            SelectFilter::make('roles')
                ->label('hata::users.index.filter_by_role')
                ->relationship('roles', 'name', fn (Builder $query) => $query->orderByDesc('is_system')->orderBy('name'))
                ->getOptionLabelFromRecordUsing(fn (Model $record): string => $record instanceof Role ? $record->displayName() : (string) $record->getAttribute('name')),
        ];
    }

    /**
     * `view`, `create`, `edit` and `delete` through `UserPolicy` (a site's narrowing of it counts), and the rules of
     * `AccessRules`: only a super admin edits a super admin and nobody edits a user stronger than themselves
     * (`userUpdateDenial()`), nobody deletes themselves, the last super admin or a stronger user
     * (`userDeletionDenial()`, with the super admins counted once per request). With a record, `view` is
     * `UserPolicy::view` or `update`: a user the actor may view but not edit opens in the read-only view, and the list
     * offers View instead of Edit. No query per row: the rules read the row's eager-loaded roles and permissions.
     */
    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        $gate = Gate::forUser($user);

        if (! $record instanceof HataUser) {
            return $gate->allows($this->permission($action));
        }

        $rules = app(AccessRules::class);

        return match ($action) {
            'view' => $gate->allows('view', $record) || $gate->allows('update', $record),
            'edit' => $gate->allows('update', $record) && $rules->userUpdateDenial($user, $record) === null,
            'delete' => $gate->allows('delete', $record) && $rules->userDeletionDenial($user, $record, $rules->superAdminCount()) === null,
            default => $gate->allows($this->permission($action)),
        };
    }

    /**
     * Rule 3 once more, inside the delete's transaction and from the database: the user is not the last super admin
     * (the rules that depend on the actor were checked by `can()` just before). The super admins' role rows are locked
     * first (`AccessRules::isLastSuperAdminLocked()`, one query, only when the user is a super admin), so two deletes
     * of the last two super admins at once run one after the other and the second is refused. Then forgets the
     * request's count.
     *
     * @throws ProtectedActionException
     */
    public function beforeDelete(Model $record): void
    {
        $rules = app(AccessRules::class);

        if ($record instanceof HataUser && $record->isSuperAdmin() && $rules->isLastSuperAdminLocked($record)) {
            throw ProtectedActionException::because('hata::users.errors.cannot_delete_last_super_admin');
        }

        $rules->forget();
    }

    /**
     * The user's e-mail verification as the edit form shows it: the date in the site's display timezone, or "not yet".
     */
    protected static function verifiedState(?Model $record): string
    {
        $verified = $record?->getAttribute('email_verified_at');

        return $verified instanceof DateTimeInterface
            ? (string) __('hata::users.form.email_verified_on', ['date' => Date::instance($verified)->tz((string) config('hata.panel.timezone'))->isoFormat('LL')])
            : (string) __('hata::users.form.email_not_verified');
    }

    /**
     * Whether the form edits the actor's own account (rule 4: the roles are locked there).
     */
    protected static function ownProfile(?Model $record, ?FormContext $context): bool
    {
        return $record !== null && $context?->actor !== null && $context->actor->getKey() === $record->getKey();
    }
}
