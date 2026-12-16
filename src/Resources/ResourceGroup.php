<?php

namespace Hata\Resources;

use Hata\Contracts\HataUser;
use Hata\Panels\Panel;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\ResourceGroupAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * One list of the records of several resources over one model (its members): Hata's Blocks list holds every active
 * block type. The list engine stays single-resource: it asks the group what it asks any resource, and wherever it
 * holds a record it asks `recordResource()`, which is the record's member. So edit links, row permissions and the
 * resource actions (`DeleteRecord`, `RestoreRecord`, `ForceDeleteRecord`, `SetRecordStatus`, `EmptyRecordTrash`,
 * `PruneRecordTrash`) work through the member, with its own fields, permissions and hooks.
 *
 * A group owns nothing: no rows of its own, no permissions, no public pages, no search index, no form and no menu item
 * of its own. It is registered in `Resources` (so the list, its routes and the list context find it), and every
 * consumer that walks the resources to act on data or to register something skips it (`Resource::isGroup()`): the
 * prune, the reindex, the permissions, the menu, `Resources::forModel()`.
 *
 * Its members must share the group's model and agree on publishing, trash and translation (one list has one set of
 * tabs); `Resources::register()` refuses it otherwise (`checkMembers()`).
 *
 * Cost: a method call per record (`memberFor()` reads the record's attributes, never a query); the members' access
 * without a record is asked once per action and user in a request (`allowedMembers()`).
 */
abstract class ResourceGroup extends Resource
{
    /**
     * Set while `membersQuery()` builds its query, so `getEloquentQuery()` leaves its own scope out.
     */
    private bool $narrowing = false;

    /**
     * The resources the group lists, all over the group's model, in the order their records' types are offered (the
     * create control). Read often: build it from what the registries hold, without a query.
     *
     * @return list<\Hata\Resources\Resource>
     */
    abstract public function members(): array;

    /**
     * The member a record belongs to, from the record's own attributes (blocks: `type`), never by query; null when no
     * member owns it (a type switched off since the page was drawn).
     */
    abstract public function memberFor(Model $record): ?Resource;

    /**
     * Narrows a query of the group's model to the records of these members (some of `members()`): for one model with
     * a column that tells the members apart, one `whereIn` (blocks: `type`). No query of its own.
     *
     * @param  Builder<Model>  $query
     * @param  list<\Hata\Resources\Resource>  $members
     */
    abstract public function scopeToMembers(Builder $query, array $members): void;

    /**
     * The records of every member (`scopeToMembers()` over `members()`); a group adds conditions or eager loads with
     * `parent::getEloquentQuery()->…`, as any resource.
     *
     * @return Builder<Model>
     */
    public function getEloquentQuery(): Builder
    {
        $query = $this->newModel()->newQuery();

        // inside `membersQuery()`, which narrows to its own members: the scope is applied once
        if (! $this->narrowing) {
            $this->scopeToMembers($query, $this->members());
        }

        return $query;
    }

    /**
     * The attributes `memberFor()` reads, selected wherever the group reads bare rows (the translations of its list's
     * records, `ResourceTranslations::load()`): none by default.
     *
     * @return list<string>
     */
    public function memberColumns(): array
    {
        return [];
    }

    /**
     * The group's records (`recordQuery()`, the panel's narrowing included) of these members only: the list's rows,
     * counts and bulk scope over the members the user may view (`allowedMembers('view')`). No query of its own.
     *
     * @param  list<\Hata\Resources\Resource>  $members
     * @return Builder<Model>
     */
    final public function membersQuery(array $members): Builder
    {
        // only the group's own members: a resource given that is not one of them (another group's, a stale list) is
        // left out, in memory, so the query can never reach records the group does not hold
        $own = array_map(fn (Resource $member): string => $member::class, $this->members());
        $members = array_values(array_filter($members, fn (Resource $member): bool => in_array($member::class, $own, true)));

        // `getEloquentQuery()` leaves out its scope over every member meanwhile (an override that skips the parent still
        // gets this narrowing): the members appear once in the query
        $this->narrowing = true;

        try {
            $query = $this->recordQuery();
        } finally {
            $this->narrowing = false;
        }

        return $query->where(fn (Builder $query) => $this->scopeToMembers($query, $members));
    }

    /**
     * The members the trash prune reaches through the group's list (`PruneRecordTrash::forResource()`): `members()` by
     * default; a group whose members can be switched off returns those too, so their trash is still pruned.
     *
     * @return list<\Hata\Resources\Resource>
     */
    public function prunableMembers(): array
    {
        return $this->members();
    }

    /**
     * The record's member, which owns its rules (permissions, title, edit page, hooks).
     *
     * @throws AuthorizationException when no member owns the record
     */
    final public function recordResource(Model $record): Resource
    {
        return $this->memberFor($record) ?? throw new AuthorizationException;
    }

    /**
     * With a record, its member decides through its own `allows()` (its `readOnly()` included); none is a no. Without
     * one, yes when any member allows the action ("may list", "may create", "may delete some").
     */
    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        if ($record !== null) {
            return $this->memberFor($record)?->allows($action, $user, $record) ?? false;
        }

        return $this->allowedMembers($action, $user) !== [];
    }

    /**
     * The members that allow the action to the user (`allows()`, without a record), in `members()`' order: for the
     * create control, the bulk scope and "Empty the trash". Asked once per action and user in a request
     * (`ResourceGroupAccess`, scoped).
     *
     * @return list<\Hata\Resources\Resource>
     */
    public function allowedMembers(string $action, HataUser $user): array
    {
        return app(ResourceGroupAccess::class)->remember($this, $action, $user, fn (): array => array_values(array_filter(
            $this->members(),
            fn (Resource $member): bool => $member->allows($action, $user),
        )));
    }

    /**
     * The members the list shows, for the values its filters hold (`$filters`, raw, as the address gives them, so
     * checked here): `allowedMembers('view')` by default. A group whose filter picks members (the Blocks list's Type)
     * narrows them, and the list's context (`ListContext::$types`, for the columns and entries that ask) and its create
     * control follow. The filter itself narrows the rows. No query.
     *
     * @param  array<string, mixed>  $filters
     * @return list<\Hata\Resources\Resource>
     */
    public function listedMembers(HataUser $user, array $filters): array
    {
        return $this->allowedMembers('view', $user);
    }

    /**
     * The members whose create page the list's create control offers: those that allow `create` and have the page,
     * in `members()`' order (the list puts a narrowed one first).
     *
     * @return list<\Hata\Resources\Resource>
     */
    public function createActions(HataUser $user): array
    {
        return array_values(array_filter($this->allowedMembers('create', $user), fn (Resource $member): bool => $member->hasPage('create')));
    }

    /**
     * The members whose trash "Empty the trash" empties for the user: those it may view (the Trash tab shows their
     * records) and delete from, so the dialog's count is what goes.
     *
     * @return list<\Hata\Resources\Resource>
     */
    public function trashMembers(HataUser $user): array
    {
        $viewed = $this->allowedMembers('view', $user);

        return array_values(array_filter($this->allowedMembers('delete', $user), fn (Resource $member): bool => in_array($member, $viewed, true)));
    }

    /**
     * The members "Empty the trash" reaches from the list with these filters: `trashMembers()` among those it lists
     * (`listedMembers()`). Empty, the list offers no "Empty the trash". No query.
     *
     * @param  array<string, mixed>  $filters
     * @return list<\Hata\Resources\Resource>
     */
    public function emptiedMembers(HataUser $user, array $filters): array
    {
        $listed = $this->listedMembers($user, $filters);

        return array_values(array_filter($this->trashMembers($user), fn (Resource $member): bool => in_array($member, $listed, true)));
    }

    /**
     * A group's list opens while it has a member.
     */
    public function isAvailable(): bool
    {
        return $this->members() !== [];
    }

    /**
     * The group itself never refuses a write: its members do (`can()` with a record).
     */
    final public function readOnly(): bool
    {
        return false;
    }

    /**
     * A group has no form: a record is created and edited on its member's pages.
     */
    final public function form(): array
    {
        return [];
    }

    /**
     * Only its list: no create or edit page of its own (a row's edit link is its member's).
     */
    public function hasPage(string $page, ?Panel $panel = null): bool
    {
        return $page === 'index' && parent::hasPage($page, $panel);
    }

    /**
     * A group has no public pages; its members may.
     */
    final public function publicAddress(): ?PublicAddress
    {
        return null;
    }

    /**
     * Whether the list draws the Publication tabs and the status column: when any member's form sets the publication.
     * Publish and Unpublish ask the record's own member (`SetRecordStatus`, the row actions).
     */
    public function publishesInForm(): bool
    {
        return array_any($this->members(), fn (Resource $member): bool => $member->publishesInForm());
    }

    /**
     * A record is named by its member's title.
     */
    public function getRecordTitle(Model $record): string
    {
        return $this->memberFor($record)?->getRecordTitle($record) ?? parent::getRecordTitle($record);
    }

    /**
     * The text of a bulk action's refusal: `$count` picked records the user may not change through their members were
     * kept. `$line` is the action's own line (`hata::resources.messages.refused_many` for a delete); a group words its
     * own (the Blocks list names the types).
     */
    public function refusedMessage(int $count, string $line = 'hata::resources.messages.refused_many'): string
    {
        return trans_choice($line, $count);
    }

    /**
     * What the "Empty the trash" dialog adds about what it empties (the members it reaches with the list's
     * narrowing), or null for the plain dialog.
     */
    public function emptyTrashScope(ListContext $context): ?string
    {
        return null;
    }

    /**
     * Refuses members that cannot share one list: a member that is itself a group, of another model than the group's,
     * one that disagrees with the others on publishing, trash or translation, or a tree. In memory.
     *
     * @throws InvalidArgumentException
     */
    final public function checkMembers(): void
    {
        foreach ($this->members() as $member) {
            $this->checkMember($member);
        }
    }

    /**
     * Refuses one member that cannot share the group's list (`checkMembers()`): also called for a member registered
     * after the group, such as a block type a module registers late (`ContentTypes::register()`). In memory.
     *
     * @throws InvalidArgumentException
     */
    final public function checkMember(Resource $member): void
    {
        $model = static::getModel();

        if ($member->isGroup()) {
            throw new InvalidArgumentException('The resource group ['.static::class.'] cannot hold the group ['.$member::class.'].');
        }

        if ($member::getModel() !== $model) {
            throw new InvalidArgumentException('The resource group ['.static::class."] is over [{$model}]: its member [".$member::class.'] is over ['.$member::getModel().'].');
        }

        if ($member->publishes() !== $this->publishes() || $member->trashes() !== $this->trashes() || $member->isTranslatable() !== $this->isTranslatable()) {
            throw new InvalidArgumentException('The resource group ['.static::class.'] cannot hold ['.$member::class.']: its members must agree on publishing, trash and translation.');
        }

        // KISS: a tree's subtree rules (trash and restore together, parents first) are not carried over a group
        if ($member->treeRelation() !== null) {
            throw new InvalidArgumentException('The resource group ['.static::class.'] cannot hold ['.$member::class.']: a member may not be a tree (treeRelation()).');
        }
    }

    /**
     * The text of a bulk action's refusal for any resource: a group's own (`refusedMessage()`), else the action's line.
     */
    final public static function refusal(Resource $resource, string $line, int $count): string
    {
        return $resource instanceof self ? $resource->refusedMessage($count, $line) : trans_choice($line, $count);
    }
}
