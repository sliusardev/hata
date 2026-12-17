<?php

namespace Hata\Resources\RelationManagers;

use Hata\Contracts\HataUser;
use Hata\Panels\Panel;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;

/**
 * Where a related resource's create or edit page goes back to when a relation manager in pages mode opened it
 * (`?return=`): the parent's edit page with the manager's tab open. Accepted only as a path of the current panel that
 * is the edit page of a resource (matched by the router, then compared with the address its edit route gives the
 * record, never by prefix), of a parent record the user may
 * view or edit, whose `?relation=` names a manager the resource lists over the child's model; anything else (another
 * site, another panel, another page, a record the user may not open, a relationship of another model) is ignored.
 *
 * It ties a new record to the parent (`fixed()`: the foreign key, or the morph type and id, of a `hasMany` or
 * `morphMany`) when the user may add one there through the manager (`allowsCreating()`), names the parent for the back link (`title()`), and gives the address to go back to (`url()`). One
 * route match and one query of the parent per parse.
 */
final readonly class ReturnAddress
{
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

        $route = self::route($parts['path']);
        $key = $route?->parameters()['record'] ?? null;

        if ($route === null || (! is_string($key) && ! is_int($key))) {
            return null;
        }

        $owner = self::ownerResource($route, $parts['path'], $key, $panel);

        if ($owner === null) {
            return null;
        }

        $manager = self::manager($owner, $relationship, $child);

        if ($manager === null) {
            return null;
        }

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
            if ($action->key === 'create') {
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
     * The route the path answers to (GET, on the current request's scheme and host, so a panel on its own domain
     * matches), bound on a copy: the router's `match()` binds the shared route, and the page's own route may be the
     * same one (the generic edit route), whose parameters it would then read as the parent's. Null when none answers.
     */
    private static function route(string $path): ?Route
    {
        $probe = Request::create(request()->getSchemeAndHttpHost().$path);
        $routes = collect(app('router')->getRoutes()->get('GET'))->partition(fn (Route $route): bool => ! $route->isFallback);

        foreach ([...$routes[0], ...$routes[1]] as $route) {
            if ($route->matches($probe)) {
                return (clone $route)->bind($probe);
            }
        }

        return null;
    }

    /**
     * The resource of the panel whose edit page (Hata's, or the one it replaces it with) this path is: the address its
     * route gives the record is the path itself (the generic routes name the resource's key, which must be its own).
     */
    private static function ownerResource(Route $route, string $path, int|string $key, Panel $panel): ?Resource
    {
        $named = $route->parameter('resource');

        foreach (app(Resources::class)->in($panel->getId()) as $resource) {
            if (($named !== null && $named !== $resource->key()) || ! $resource->hasPage('edit', $panel)) {
                continue;
            }

            if (parse_url($resource->getUrl('edit', ['record' => $key], $panel), PHP_URL_PATH) === $path) {
                return $resource;
            }
        }

        return null;
    }

    /**
     * The manager the parent's resource lists for the relationship, when its related model is the child's.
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

            return $relation instanceof Relation && $relation->getRelated()::class === $child::getModel() ? $manager : null;
        }

        return null;
    }
}
