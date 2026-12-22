<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\ContentTabPosition;
use Hata\Resources\RelationManagers\RelationGroup;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\RelationManagers\RelationManagerRegistry;
use Hata\Resources\Resource;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Features\SupportQueryString\BaseUrl;

/**
 * The relation managers under a record on its edit page (`Resource::getRelations()`, `Hata::relations()`): a tab per
 * manager or group the user may see (`canViewForRecord()`), each with its badge, every count in one query on the record
 * (`relationTabs()`); with one tab and no combined form a heading instead of a tab bar. The open tab is
 * `?relation=<relationship>` (a group's: its open member's); none, or one the user may not see, opens the first, or the
 * form when it shares the tabs (`hasCombinedRelationManagerTabsWithContent()`). Only the open manager's component is
 * mounted, lazily, right after the page.
 *
 * An edit page without managers (or a create page, or a record in the trash) reads, binds and draws nothing of them: no
 * query, no component, no `?relation=` binding.
 *
 * @property-read array<string, array{label: string, icon: string|null, badge: string|null, group: bool, members: array<string, array{class: class-string<RelationManager>, label: string, icon: string|null, badge: string|null}>}> $relationTabs
 */
trait ShowsRelationManagers
{
    /**
     * The open tab under the record: a manager's relationship; empty for the first tab (the form, when it is one).
     * Bound to `?relation=` only on a page with managers (`mountRelationManagers()`).
     */
    public string $relation = '';

    /**
     * The record's resource.
     */
    abstract protected function relationOwnerResource(): Resource;

    /**
     * The record the managers list the related records of; null on the create page or for a record in the trash.
     */
    abstract protected function relationOwnerRecord(): ?Model;

    /**
     * Binds `?relation=` to the open tab on a page with managers (the first tab out of the address), and opens the one
     * it names (else the first).
     */
    protected function mountRelationManagers(): void
    {
        if (! $this->hasRelationManagers()) {
            return;
        }

        // Livewire's `queryString()` (and `queryString<Trait>()`) is read before the component's `mount()`, when the
        // resource and its record are not known yet, so it cannot tell whether the page has managers: the binding is
        // added here, and the first value read from the request by hand (the attribute's own read has passed).
        // The first tab stays out of the address, as a list's default tab does (`HasListTabs`).
        $first = $this->firstRelation();
        $this->setPropertyAttribute('relation', new BaseUrl(as: 'relation', except: $first));
        // the form's tab after the managers is an empty `relation` in the address: there, but read as null
        $query = request()->query();
        $this->relation = array_key_exists('relation', $query) ? (is_string($query['relation']) ? $query['relation'] : '') : $first;
        $this->relation = $this->openRelation();
    }

    /**
     * A manager changed its records (`hata-relations-changed`): the tabs' badges are read again on this render.
     */
    #[On('hata-relations-changed')]
    public function relationsChanged(): void
    {
        unset($this->relationTabs);
    }

    /**
     * A known relationship, else the first tab.
     */
    public function updatedRelation(): void
    {
        $this->relation = $this->openRelation();
    }

    /**
     * Whether the record's resource has managers at all (code only, no query; none on the create page or in the trash).
     */
    public function hasRelationManagers(): bool
    {
        return $this->relationOwnerRecord() !== null && app(RelationManagerRegistry::class)->for($this->relationOwnerResource()) !== [];
    }

    /**
     * Whether the form shares the tabs under the record (`hasCombinedRelationManagerTabsWithContent()`), as their first.
     */
    public function combinesRelationTabs(): bool
    {
        return $this->relationTabs !== [] && $this->relationOwnerResource()->hasCombinedRelationManagerTabsWithContent();
    }

    /**
     * The tabs under the record the user sees, keyed by their first member's relationship: label, icon, badge and
     * members (one for a manager, several for a group), each member with its class, label, icon and badge. The counts of
     * every member that shows one are read in one query on the record. Empty, with no query, without managers.
     *
     * @return array<string, array{label: string, icon: string|null, badge: string|null, group: bool, members: array<string, array{class: class-string<RelationManager>, label: string, icon: string|null, badge: string|null}>}>
     */
    #[Computed]
    public function relationTabs(): array
    {
        $record = $this->relationOwnerRecord();

        if ($record === null) {
            return [];
        }

        $resource = $this->relationOwnerResource();
        $entries = app(RelationManagerRegistry::class)->for($resource);

        if ($entries === []) {
            return [];
        }

        $user = Auth::user();

        if (! $user instanceof HataUser) {
            return [];
        }

        $tabs = [];
        $counted = [];

        foreach ($entries as $entry) {
            $members = [];

            foreach ($entry instanceof RelationGroup ? $entry->managers : [$entry] as $class) {
                $manager = $class::forOwner($resource, $record);

                if (! $manager->canViewForRecord($record, $user)) {
                    continue;
                }

                $relationship = $class::getRelationshipName();
                $badge = $manager->getBadge($record);
                $members[$relationship] = ['class' => $class, 'label' => $manager->getTitle(), 'icon' => $manager->getIcon(), 'badge' => $badge];

                if ($badge === null && $class::showsCount()) {
                    $counted[$relationship] = $manager;
                }
            }

            if ($members === []) {
                continue;
            }

            $first = (string) array_key_first($members);
            $group = $entry instanceof RelationGroup;
            $tabs[$first] = [
                'label' => $group ? VendorTranslations::label($entry->label) : $members[$first]['label'],
                'icon' => $group ? $entry->getIcon() : $members[$first]['icon'],
                'badge' => null,
                'group' => $group,
                'members' => $members,
            ];
        }

        $counts = $this->relationCounts($record, $counted);

        foreach ($tabs as $key => $tab) {
            $sum = null;
            $members = [];

            foreach ($tab['members'] as $relationship => $member) {
                if (isset($counts[$relationship])) {
                    $member['badge'] = (string) $counts[$relationship];
                    $sum = ($sum ?? 0) + $counts[$relationship];
                }

                $members[$relationship] = $member;
            }

            $tab['members'] = $members;
            // a manager's tab carries its own badge; a group's sums its members' counts
            $tab['badge'] = $tab['group'] ? ($sum === null ? null : (string) $sum) : $members[$key]['badge'];
            $tabs[$key] = $tab;
        }

        return $tabs;
    }

    /**
     * The open manager's relationship: `$relation` when the user sees it, else the first tab's first member; empty when
     * the form's tab is open (it shares the tabs) or there is no tab.
     */
    public function openRelation(): string
    {
        $tabs = $this->relationTabs;

        foreach ($tabs as $tab) {
            if (isset($tab['members'][$this->relation])) {
                return $this->relation;
            }
        }

        return $this->relation === '' && $this->combinesRelationTabs() ? '' : $this->firstRelation();
    }

    /**
     * What the page opens on: the first manager's relationship, or empty for the form's tab when it stands first.
     */
    private function firstRelation(): string
    {
        return $this->relationTabs === [] || ($this->combinesRelationTabs() && ! $this->formTabIsLast())
            ? ''
            : (string) array_key_first($this->relationTabs);
    }

    /**
     * Whether the form's tab stands after the managers' (`getContentTabPosition()`).
     */
    public function formTabIsLast(): bool
    {
        return $this->relationOwnerResource()->getContentTabPosition() === ContentTabPosition::After;
    }

    /**
     * The key of the tab holding the open manager; empty for the form's tab.
     */
    public function openRelationTab(): string
    {
        $open = $this->openRelation();

        foreach ($this->relationTabs as $key => $tab) {
            if (isset($tab['members'][$open])) {
                return (string) $key;
            }
        }

        return '';
    }

    /**
     * The class of the manager of a relationship the user sees.
     *
     * @return class-string<RelationManager>
     */
    public function relationManagerClass(string $relationship): string
    {
        foreach ($this->relationTabs as $tab) {
            if (isset($tab['members'][$relationship])) {
                return $tab['members'][$relationship]['class'];
            }
        }

        abort(404);
    }

    /**
     * The counts of the managers by relationship, in one query on the record: a `withCount` each, over the manager's
     * constraints (the related resource's base query and `modifyQueryUsing()`). None without a counted manager.
     *
     * @param  array<string, RelationManager>  $managers
     * @return array<string, int>
     */
    private function relationCounts(Model $record, array $managers): array
    {
        if ($managers === []) {
            return [];
        }

        $query = $record->newModelQuery()->whereKey($record->getKey())->select($record->getQualifiedKeyName());
        $aliases = [];

        foreach ($managers as $relationship => $manager) {
            $alias = 'hata_relation_'.count($aliases);
            $aliases[$relationship] = $alias;
            $query->withCount(["{$relationship} as {$alias}" => fn (Builder $related) => $manager->constrain($related)]);
        }

        $row = (array) $query->toBase()->first();

        return array_map(fn (string $alias): int => (int) ($row[$alias] ?? 0), $aliases);
    }
}
