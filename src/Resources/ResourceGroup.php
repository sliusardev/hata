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
use LogicException;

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
     * The records of every member: the members' own scopes combined. For one model with a column that tells the
     * members apart that is one `whereIn`, which the subclass writes; there is no generic union, and the model's whole
     * table is never a group's by default.
     *
     * @return Builder<Model>
     *
     * @throws LogicException when the group does not write it
     */
    public function getEloquentQuery(): Builder
    {
        throw new LogicException('The resource group ['.static::class.'] must write its getEloquentQuery(): its members\' scopes combined.');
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
     * Whether the list shows the Publication tabs and actions: when any member's form sets the publication.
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
     * or one that disagrees with the others on publishing, trash or translation. In memory.
     *
     * @throws InvalidArgumentException
     */
    final public function checkMembers(): void
    {
        $model = static::getModel();

        foreach ($this->members() as $member) {
            if ($member->isGroup()) {
                throw new InvalidArgumentException('The resource group ['.static::class.'] cannot hold the group ['.$member::class.'].');
            }

            if ($member::getModel() !== $model) {
                throw new InvalidArgumentException('The resource group ['.static::class."] is over [{$model}]: its member [".$member::class.'] is over ['.$member::getModel().'].');
            }

            if ($member->publishes() !== $this->publishes() || $member->trashes() !== $this->trashes() || $member->isTranslatable() !== $this->isTranslatable()) {
                throw new InvalidArgumentException('The resource group ['.static::class.'] cannot hold ['.$member::class.']: its members must agree on publishing, trash and translation.');
            }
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
