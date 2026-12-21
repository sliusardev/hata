<?php

namespace Hata\Resources\RelationManagers;

use Hata\Contracts\HataUser;
use Hata\Panels\Panel;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Where a related resource's create or edit page goes back to when a relation manager in pages mode opened it
 * (`?return=`): the parent's edit page with the manager's tab open. Accepted only as a path of the current panel that
 * is the edit page of a resource of that panel (the address its edit page gives the record it names, never compared
 * by prefix; no route matched), of a parent record the user may view or edit, whose `?relation=` names a manager the resource lists over the child's model; anything else (another
 * site, another panel, another page, a record the user may not open, a relationship of another model) is ignored.
 *
 * It ties a new record to the parent (`fixed()`: the foreign key, or the morph type and id, of a `hasMany` or
 * `morphMany`) when the user may add one there through the manager (`allowsCreating()`), names the parent for the back link (`title()`), and gives the address to go back to (`url()`). No
 * route is read; one query of the parent per parse.
 */
final readonly class ReturnAddress
{
    /**
     * A record key no record has, written into a resource's edit address to find where a key sits in it.
     */
    private const string PROBE = '918273645546372819';

    /**
     * @param  class-string<RelationManager>  $manager
     */
    private function __construct(
        public Resource $ownerResource,
        public Model $owner,
        public string $relationship,
        public string $manager,
        private Panel $panel,
    ) {}

    /**
     * The address the page was given, when it is the parent's edit page of a relation over `$child`'s model; else null.
     */
    public static function parse(?string $return, Panel $panel, Resource $child): ?self
    {
        $user = Auth::user();

        if ($return === null || $return === '' || ! $user instanceof HataUser) {
            return null;
        }

        // only a path of this site: no scheme, host, backslash or control character (a browser reads `/\evil` as `//evil`)
        if (! str_starts_with($return, '/') || str_starts_with($return, '//') || preg_match('~[\x00-\x1F\x7F\\\\]~', $return) === 1 || mb_strlen($return) > 2000) {
            return null;
        }

        $parts = parse_url($return);

        if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || ! isset($parts['path'])) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);
        $relationship = $query['relation'] ?? null;

        if (! is_string($relationship) || $relationship === '') {
            return null;
        }

        $found = self::owner($parts['path'], $relationship, $panel, $child);

        if ($found === null) {
            return null;
        }

        [$owner, $key, $manager] = $found;

        $record = $owner->recordQuery()->whereKey($key)->first();

        if ($record === null || (! $owner->allows('view', $user, $record) && ! $owner->allows('edit', $user, $record))) {
            return null;
        }

        return new self($owner, $record, $relationship, $manager, $panel);
    }

    /**
     * The parent's edit page with the manager's tab open.
     */
    public function url(): string
    {
        return $this->ownerResource->getUrl('edit', ['record' => $this->owner->getKey(), 'relation' => $this->relationship], $this->panel);
    }

    /**
     * The parent's title, for the back link and the tie.
     */
    public function title(): string
    {
        return $this->ownerResource->getRecordTitle($this->owner);
    }

    /**
     * The back link's label: the parent's model label and title ("Maker: Bosch"), never a title alone, which may read
     * like the related list's label.
     */
    public function backLabel(): string
    {
        return (string) __('hata::resources.relations.back_to', ['label' => $this->ownerResource->modelLabel(), 'title' => $this->title()]);
    }

    /**
     * The note of a create page whose new record is tied to the parent, naming its model label and title.
     */
    public function tieNote(): string
    {
        return (string) __('hata::resources.relations.adding_to', ['label' => $this->ownerResource->modelLabel(), 'title' => $this->title()]);
    }

    /**
     * The attributes a new record created for the parent is given, never from the form: the foreign key of a `hasMany`,
     * the morph type and id of a `morphMany`; none on a many-to-many (pages mode creates none there).
     *
     * @return array<string, mixed>
     */
    public function fixed(): array
    {
        $relation = $this->relation();

        if (! $relation instanceof HasOneOrMany) {
            return [];
        }

        $fixed = [$relation->getForeignKeyName() => $relation->getParentKey()];

        if ($relation instanceof MorphOneOrMany) {
            $fixed[$relation->getMorphType()] = $relation->getMorphClass();
        }

        return $fixed;
    }

    /**
     * The parent's language, when both the parent and `$child` follow one: a new record tied to the parent is made in
     * it, and may not take another; else null.
     */
    public function locale(Resource $child): ?string
    {
        if (! $this->ownerResource->isTranslatable() || ! $child->isTranslatable()) {
            return null;
        }

        $locale = $this->owner->getAttribute('locale');

        return is_string($locale) && $locale !== '' ? $locale : null;
    }

    /**
     * Whether the user may add a record to the parent through the manager, as its `create` would: `edit` on the parent,
     * the manager not read-only and its tab shown, and its `create` action there and allowed (the related resource's
     * `create` with it). The back link needs only `view` or `edit`; the tie needs this.
     */
    public function allowsCreating(HataUser $user): bool
    {
        if (! $this->ownerResource->allows('edit', $user, $this->owner)) {
            return false;
        }

        $manager = ($this->manager)::forOwner($this->ownerResource, $this->owner);

        if ($manager->isReadOnly() || ! $manager->canViewForRecord($this->owner, $user)) {
            return false;
        }

        foreach ($manager->headerActions() as $action) {
            if ($action->getName() === 'create') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return Relation<Model, Model, mixed>
     */
    private function relation(): Relation
    {
        $relation = $this->owner->{$this->relationship}();
        assert($relation instanceof Relation);

        return $relation;
    }

    /**
     * The resource of the panel whose edit page this path is, the record key it names, and the manager it lists for the
     * relationship over the child's model; null when none. No route is matched (nor bound, nor every route of a cached
     * collection read): for each resource of the panel with such a manager, the address its edit page gives a probe key
     * is split around the key, and the path must be that address for the key it holds (compared again through
     * `getUrl()`, so a replaced edit page and a cluster's are read as the resource writes them).
     *
     * @return array{0: resource, 1: string, 2: class-string<RelationManager>}|null
     */
    private static function owner(string $path, string $relationship, Panel $panel, Resource $child): ?array
    {
        foreach (app(Resources::class)->in($panel->getId()) as $resource) {
            if (! $resource->hasPage('edit', $panel)) {
                continue;
            }

            $manager = self::manager($resource, $relationship, $child);
            $key = $manager !== null ? self::keyIn($resource, $path, $panel) : null;

            if ($manager !== null && $key !== null) {
                return [$resource, $key, $manager];
            }
        }

        return null;
    }

    /**
     * The record key `$path` names as the resource's edit page in the panel, or null.
     */
    private static function keyIn(Resource $resource, string $path, Panel $panel): ?string
    {
        try {
            $probe = (string) parse_url($resource->getUrl('edit', ['record' => self::PROBE], $panel), PHP_URL_PATH);
        } catch (Throwable) {
            return null;
        }

        [$before, $after] = array_pad(explode(self::PROBE, $probe, 2), 2, null);

        if ($after === null || ! str_starts_with($path, $before) || ! str_ends_with($path, $after) || strlen($path) <= strlen($before) + strlen($after)) {
            return null;
        }

        $key = rawurldecode(substr($path, strlen($before), strlen($path) - strlen($before) - strlen($after)));

        if ($key === '' || str_contains($key, '/') || (in_array($resource->newModel()->getKeyType(), ['int', 'integer'], true) && ! ctype_digit($key))) {
            return null;
        }

        return parse_url($resource->getUrl('edit', ['record' => $key], $panel), PHP_URL_PATH) === $path ? $key : null;
    }

    /**
     * The manager the parent's resource lists for the relationship, when its related resource is the child (or a group
     * holding it): the same model is not enough, since content types share `Entry`.
     *
     * @return class-string<RelationManager>|null
     */
    private static function manager(Resource $owner, string $relationship, Resource $child): ?string
    {
        foreach (RelationManagerRegistry::managersOf(app(RelationManagerRegistry::class)->for($owner)) as $manager) {
            if ($manager::getRelationshipName() !== $relationship) {
                continue;
            }

            $relation = $owner->newModel()->{$relationship}();

            if (! $relation instanceof Relation || $relation->getRelated()::class !== $child::getModel()) {
                return null;
            }

            // the manager's own related resource (`$relatedResource`, else the related model's), or a member of that
            // group: another resource over the same model (a sibling content type, all `Entry`) is not tied
            $resources = app(Resources::class);
            $named = $manager::relatedResourceClass();
            $related = $named !== null ? $resources->byClass($named) : $resources->forModel($relation->getRelated());
            $candidates = $related instanceof ResourceGroup ? $related->members() : array_filter([$related]);

            foreach ($candidates as $candidate) {
                if ($candidate->key() === $child->key()) {
                    return $manager;
                }
            }

            return null;
        }

        return null;
    }
}
