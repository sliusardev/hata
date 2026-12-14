<?php

namespace Hata\Resources;

use Hata\Actions\Roles\SyncRolePermissions;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Models\Role;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Permissions\AccessRules;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The roles in the admin: Hata's own (core) resource, at `<admin>/roles` (`admin.roles.index|create|edit`), with
 * Hata's `roles.*` permissions and menu item. A site changes it by subclassing it and naming the subclass in
 * `hata.roles.resource`; the protection rules (1, 5, 6, 7) stay here and in `SyncRolePermissions`.
 *
 * The permission matrix is a `CheckboxList` of the registry's permissions in their groups, a permission the actor may
 * not grant disabled (rule 5), saved after the role through `SyncRolePermissions`. The super-admin role opens in the
 * view mode (`can('edit')` is false): it has every permission and nothing of it changes.
 *
 * The list costs a fixed number of queries whatever the number of rows: the page with its two counts (one `withCount`
 * of users and permissions) and the page's count.
 */
class RoleResource extends Resource
{
    public static string $model = Role::class;

    public function kind(): ResourceKind
    {
        return ResourceKind::Core;
    }

    /**
     * The format of a technical name: lowercase letters and digits in words joined by single hyphens.
     */
    public const string NAME_FORMAT = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /**
     * Always `roles`, whatever a subclass is called: the pages, routes and permissions are Hata's `roles`.
     */
    final public function key(): string
    {
        return 'roles';
    }

    public function modelLabel(): string
    {
        return (string) __('hata::roles.label');
    }

    public function pluralModelLabel(): string
    {
        return (string) __('hata::roles.index.title');
    }

    public function navigationIcon(): string
    {
        return 'shield-check';
    }

    public function navigationGroup(): string
    {
        return 'administration';
    }

    public function navigationSort(): int
    {
        return 20;
    }

    /**
     * The roles of the `web` guard, Hata's.
     *
     * @return Builder<Model>
     */
    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('guard_name', 'web');
    }

    /**
     * Technical names are unique per guard.
     */
    public function scopeFor(Builder $query, ?Model $record): Builder
    {
        return $query->where('guard_name', 'web');
    }

    /**
     * In the order they were made: the system roles first (seeded first), then the site's.
     *
     * @return array{string, 'asc'|'desc'}
     */
    public function defaultSort(): array
    {
        return ['id', 'asc'];
    }

    /**
     * A role is named by its display name (a system role's translated name, a custom role's label).
     */
    public function getRecordTitle(Model $record): string
    {
        return $record instanceof Role ? $record->displayName() : parent::getRecordTitle($record);
    }

    public function recordTitleAttribute(): ?string
    {
        return 'label';
    }

    public function form(): array
    {
        return [
            Section::make('hata::roles.form.details')->schema([
                Placeholder::make('system_name')
                    ->content('hata::roles.form.system_name')
                    ->visible(fn (?Model $record): bool => self::isSystem($record)),
                // a system role's name is translated, so its label is not shown
                TextInput::make('label')
                    ->label('hata::roles.form.label')
                    ->required()
                    ->hidden(fn (?Model $record): bool => self::isSystem($record)),
                // left empty, made from the label on save (`beforeCreate()`); set once, at creation
                TextInput::make('name')
                    ->label('hata::roles.form.name')
                    ->placeholder('hata::roles.form.name_placeholder')
                    ->helperText('hata::roles.form.name_description')
                    ->rules(['regex:'.self::NAME_FORMAT])
                    ->unique()
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->disabled(fn (?Model $record): bool => $record !== null),
            ]),
            Section::make('hata::roles.form.permissions')->schema([
                Placeholder::make('super_admin_note')
                    ->content(fn (): HtmlString => new HtmlString('<strong>'.e(__('hata::roles.form.super_admin_heading')).'</strong><br>'.e(__('hata::roles.form.super_admin_description'))))
                    ->visible(fn (?Model $record): bool => self::isSuperAdmin($record)),
                CheckboxList::make('permissions')
                    ->label(false)
                    ->helperText('hata::roles.form.permissions_description')
                    ->options(fn (): array => self::permissionOptions())
                    ->columns(['default' => 1, 'sm' => 2])
                    ->bulkToggleable()
                    // rule 5: a permission the actor does not hold keeps its state, and says why
                    ->disableOptionWhen(fn (string $value, ?FormContext $context): bool => ! isset(self::grantable($context)[$value]))
                    ->descriptions(fn (?FormContext $context): array => array_fill_keys(
                        array_values(array_diff(app(PermissionRegistry::class)->all(), array_keys(self::grantable($context)))),
                        'hata::roles.form.permission_unavailable',
                    ))
                    // a permission no longer registered (stale, `hata:permissions-sync`) is left out: a save drops it
                    ->formatStateUsing(fn (?Model $record): array => $record instanceof Role
                        ? array_values(array_intersect($record->permissions->pluck('name')->all(), app(PermissionRegistry::class)->all()))
                        : [])
                    ->saveRelationshipsUsing(function (Model $record, array $state, ?FormContext $context): void {
                        if (! $record instanceof Role || ! $context?->actor instanceof HataUser) {
                            return;
                        }

                        app(SyncRolePermissions::class)->handle($context->actor, $record, array_values(array_map(strval(...), $state)));
                    })
                    ->hidden(fn (?Model $record): bool => self::isSuperAdmin($record)),
            ]),
        ];
    }

    public function table(): array
    {
        return [
            ViewColumn::make('label')->view('hata::partials.admin.roles.name-cell')->label('hata::roles.index.columns.name'),
            TextColumn::make('name')->label('hata::roles.index.columns.technical_name')->sortable()->visibleFrom('md'),
            TextColumn::make('users_count')->counts('users')->label('hata::roles.index.columns.users')->sortable(),
            TextColumn::make('permissions_count')
                ->counts('permissions')
                ->label('hata::roles.index.columns.permissions')
                ->sortable()
                ->formatStateUsing(fn (mixed $state, Model $record): mixed => $record instanceof Role && $record->isSuperAdmin() ? __('hata::roles.all_permissions') : $state)
                ->visibleFrom('md'),
        ];
    }

    /**
     * `view`, `create`, `edit` and `delete` through `RolePolicy`, and the rules: the super-admin role is never edited
     * (rule 1: it opens in the view mode), a system role never deleted (rules 1 and 6). A role in use is offered
     * Delete, whose dialog says why it cannot be deleted (`deletionDenial()`, rule 7).
     */
    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        $gate = Gate::forUser($user);

        if (! $record instanceof Role) {
            return $gate->allows($this->permission($action));
        }

        return match ($action) {
            'view' => $gate->allows('view', $record),
            'edit' => $gate->allows('update', $record) && app(AccessRules::class)->roleUpdateDenial($record) === null,
            'delete' => $gate->allows('delete', $record) && ! $record->is_system && ! $record->isSuperAdmin(),
            default => $gate->allows($this->permission($action)),
        };
    }

    /**
     * Rules 1, 6 and 7 as a translated reason: the super-admin role, a system role, a role assigned to users (with
     * their count: the list's `users_count` when loaded, else one query).
     */
    public function deletionDenial(Model $record, HataUser $user): ?string
    {
        if (! $record instanceof Role) {
            return null;
        }

        if ($record->isSuperAdmin()) {
            return (string) __('hata::roles.errors.super_admin_locked');
        }

        if ($record->is_system) {
            return (string) __('hata::roles.errors.cannot_delete_system');
        }

        $count = $record->getAttribute('users_count');
        $users = is_numeric($count) ? (int) $count : $record->users()->count();

        return $users > 0
            ? (string) __('hata::roles.delete.in_use', ['name' => $record->displayName(), 'users' => trans_choice('hata::users.count', $users)])
            : null;
    }

    /**
     * A new role is a site's own (`is_system` off) on the web guard, and its technical name left empty is made from
     * the label (a transliterated slug), refused when that is empty or taken.
     *
     * @throws ValidationException
     */
    public function beforeCreate(Model $record, array $data): void
    {
        if (! $record instanceof Role) {
            return;
        }

        $record->setAttribute('is_system', false);
        $record->setAttribute('guard_name', 'web');

        if (filled($data['name'] ?? null)) {
            return;
        }

        $name = Str::slug(is_string($data['label'] ?? null) ? $data['label'] : '');

        if ($name === '' || preg_match(self::NAME_FORMAT, $name) !== 1) {
            throw ValidationException::withMessages(['data.name' => __('hata::roles.errors.name_from_label')]);
        }

        if (Role::query()->where('guard_name', 'web')->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['data.name' => __('validation.unique', ['attribute' => __('hata::roles.form.name')])]);
        }

        $record->setAttribute('name', $name);
    }

    /**
     * Rule 1 inside the save's transaction: the super-admin role never changes.
     *
     * @throws ProtectedActionException
     */
    public function beforeSave(Model $record, array $data): void
    {
        $denial = $record instanceof Role ? app(AccessRules::class)->roleUpdateDenial($record) : null;

        if ($denial !== null) {
            throw ProtectedActionException::because($denial);
        }
    }

    /**
     * Rules 1, 6 and 7 once more, inside the delete's transaction and from the database.
     *
     * @throws ProtectedActionException
     */
    public function beforeDelete(Model $record): void
    {
        if (! $record instanceof Role) {
            return;
        }

        $denial = app(AccessRules::class)->roleDeletionDenial($record);

        if ($denial !== null) {
            throw ProtectedActionException::because($denial, ['users' => trans_choice('hata::users.count', $record->users()->count())]);
        }

        app(AccessRules::class)->forget();
    }

    /**
     * The matrix's options: the registry's permissions in their groups, `group label => [name => label]`.
     *
     * @return array<string, array<string, string>>
     */
    protected static function permissionOptions(): array
    {
        $registry = app(PermissionRegistry::class);
        $options = [];

        foreach ($registry->groups() as $group => $permissions) {
            $label = $registry->groupLabel($group);
            // two groups translated alike stay apart
            $key = isset($options[$label]) ? "{$label} ({$group})" : $label;

            foreach ($permissions as $permission) {
                $options[$key][$permission] = $registry->permissionLabel($permission);
            }
        }

        return $options;
    }

    /**
     * The permissions the form's actor may grant (rule 5), as a set `name => true`: the actor's own permission names,
     * every permission for a super admin, worked out once per actor and request (`AccessRules::grantableSet()`), so
     * the matrix asks it per option at no cost.
     *
     * @return array<string, true>
     */
    protected static function grantable(?FormContext $context): array
    {
        $actor = $context?->actor;

        if (! $actor instanceof HataUser) {
            return [];
        }

        return app(AccessRules::class)->grantableSet($actor);
    }

    protected static function isSystem(?Model $record): bool
    {
        return $record instanceof Role && $record->is_system;
    }

    protected static function isSuperAdmin(?Model $record): bool
    {
        return $record instanceof Role && $record->isSuperAdmin();
    }
}
