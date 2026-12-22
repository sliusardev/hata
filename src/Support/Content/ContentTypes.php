<?php

namespace Hata\Support\Content;

use Hata\Content\BlocksResource;
use Hata\Content\BlockType;
use Hata\Content\ContentType;
use Hata\Content\TermFilter;
use Hata\Content\Types\HomeType;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\FormPlace;
use Hata\Forms\Schema;
use Hata\Hata;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\PublicSite\PublicSources;
use InvalidArgumentException;
use LogicException;
use ReflectionMethod;

/**
 * The content types the site knows (pages, later posts), registered by service providers.
 */
class ContentTypes
{
    /**
     * The permission actions a type gets under its key unless it declares others (`ContentType::permissionActions()`).
     */
    public const array ACTIONS = ['view', 'create', 'edit', 'delete'];

    /**
     * @var array<string, ContentType>
     */
    private array $types = [];

    private readonly PermissionRegistry $permissions;

    public function __construct(?PermissionRegistry $permissions = null)
    {
        $this->permissions = $permissions ?? app(PermissionRegistry::class);
    }

    /**
     * Adds the type and registers its permissions (`permissionActions()`), so a type registered at any time (by a module, or a test)
     * is seen by `hata:permissions-sync` and the role matrix. Refuses a key already registered or already a permission
     * group (a page's, a resource's, Hata's own `users`). A base that is not one slug in some language of the catalogue
     * is assertValidBases()' (the suite, `hata:content-type`, `hata:content-check`), not a request's. Also refuses a base that another public source (a module's, not content) claims in some language
     * (assertBasesFree()), anything in `fields()` that is neither a field nor a container (a `Section`, `Tabs`, …), a
     * field anywhere in them that does not apply to a content type (`Field::problemIn()`), and a field named like a JSON
     * column (`fields`, `shared`) or like a field of Hata's own content form (`ContentType::FORM_KEYS`, `terms_<key>`).
     * Refuses the key `home` for any type but a `HomeType` (the home page's, `hata.content.home`).
     * A type is also a resource of kind `Content` (`Resources::register()`, in the admin), found by its key wherever a
     * resource is; a taxonomy adds its filter to its types' lists (`TermFilter`). Costs no query.
     *
     * @throws InvalidArgumentException
     * @throws LogicException when the type does not declare `key()`
     */
    public function register(ContentType $type): static
    {
        if ((new ReflectionMethod($type, 'key'))->getDeclaringClass()->getName() === Resource::class) {
            throw new LogicException('The content type ['.$type::class.'] must declare key().');
        }

        if (preg_match('/\A[a-z0-9_-]+\z/', $type->key()) !== 1) {
            throw new InvalidArgumentException("Invalid content type key [{$type->key()}].");
        }

        // the home's key is the home type's (`hata.content.home`), never a site's own type's
        if ($type->key() === HomeType::KEY && ! $type instanceof HomeType) {
            throw new InvalidArgumentException('The content type ['.$type::class.'] cannot use the key ['.HomeType::KEY.']: it is the home page\'s (`hata.content.home`). Give the type another key, or extend '.HomeType::class.' and name it in `hata.content.home`.');
        }

        if (($refusal = BlocksResource::keyRefusal($type->key(), 'content type')) !== null) {
            throw new InvalidArgumentException($refusal);
        }

        if (isset($this->types[$type->key()])) {
            throw new InvalidArgumentException("The content type [{$type->key()}] is already registered.");
        }

        // a block type joins All blocks whenever it registers, so it is checked as the group checks its members
        if ($type instanceof BlockType) {
            (new BlocksResource)->checkMember($type);
        }

        if (array_key_exists($type->key(), $this->permissions->groups())) {
            throw new InvalidArgumentException("The content type [{$type->key()}] cannot be registered: its key is already the permission group [{$type->key()}] of another part of the admin, whose permissions it would share. Give the type another key.");
        }

        /** @var array<mixed> $components what a site's `fields()` may hold, whatever its declared type */
        $components = $type->fields();

        foreach (Schema::fields(Schema::components($components, "The content type [{$type->key()}]")) as $field) {
            if ($field instanceof Placeholder) {
                $field->ensureShowsSomething();
            }

            // `fields` and `shared` are the JSON columns' own names: `$get('fields.phone')` must stay a raw path
            if (in_array($field->name, ['fields', 'shared'], true)) {
                throw new InvalidArgumentException("The field [{$field->name}] of the content type [{$type->key()}] is named like the column that stores the type's fields. Give it another name.");
            }

            // `$get('title')` in the type's fields reads its own field by that name, so Hata's would be out of reach
            if (in_array($field->name, ContentType::FORM_KEYS, true) || str_starts_with($field->name, ContentType::TERMS_PREFIX)) {
                throw new InvalidArgumentException("The field [{$field->name}] of the content type [{$type->key()}] is named like a field of Hata's own content form (".implode(', ', ContentType::FORM_KEYS).', '.ContentType::TERMS_PREFIX.'<taxonomy>). Give it another name.');
            }

            $problem = $field->problemIn(FormPlace::ContentType);

            if ($problem !== null) {
                throw new InvalidArgumentException("The field [{$field->name}] of the content type [{$type->key()}] {$problem}");
            }

            if ($field->isShared && ! $field->canBeShared()) {
                throw new InvalidArgumentException("The field [{$field->name}] of the content type [{$type->key()}] is shared, but its values belong to each translation: it cannot be shared.");
            }
        }

        $this->assertBasesFree($type);

        $this->types[$type->key()] = $type;
        $this->permissions->register($type->key(), [...$type->permissionActions(), ...($type->getExporter() !== null ? ['export'] : [])], $type->translationGroup('permissions'));

        // a taxonomy's filter on the lists of the types it classifies (no query: its options are read by a list)
        if ($type->isTaxonomy()) {
            Hata::filters('content.@records')->add(TermFilter::for($type));
        }

        // into the resource registry once it is built (it takes the types registered so far when it is): building it
        // here would boot the resources' models before Eloquent's event dispatcher is set, losing their model events
        if (app()->resolved(Resources::class)) {
            app(Resources::class)->registerContent($type);
        }

        return $this;
    }

    /**
     * Refuses a routable type whose base (its public address's, `ContentType::publicAddress()`, the one it registers
     * with), in some language of the catalogue, a public source claims for another owner
     * (PublicSources::claims()): a resource (the `resources` source's, by target) or a module's source. Another content
     * type is no clash here, as before content's types joined the resources' source: the earlier registered answers. Costs nothing before any source is registered (a source added later checks content's bases itself) and
     * on a production web request (PublicSources::checksBases()); otherwise one base() call per catalogue language
     * and the sources' claims, in memory.
     *
     * @throws InvalidArgumentException
     */
    private function assertBasesFree(ContentType $type): void
    {
        if (! $type->routable() || ! app()->resolved(PublicSources::class) || ! PublicSources::checksBases()) {
            return;
        }

        $sources = app(PublicSources::class);

        if ($sources->all() === []) {
            return;
        }

        // the type's own claim (an earlier registry's type of the key, still in `Resources`) is no clash, nor another
        // type's
        $claims = $sources->claims(except: $type->target());
        $types = array_map(fn (ContentType $other): string => $other->target(), $this->types);

        $address = $type->publicAddress();

        foreach (PublicSources::basesAcross(fn (string $locale): array => [(string) $address?->baseFor($locale)]) as $base) {
            if (isset($claims[$base]) && ! in_array($claims[$base], $types, true)) {
                throw new InvalidArgumentException("The public base [{$base}] of content type [{$type->key()}] is already claimed by [{$claims[$base]}].");
            }
        }
    }

    /**
     * @return array<string, ContentType>
     */
    public function all(): array
    {
        return $this->types;
    }

    /**
     * The keys switched off in Site settings → Content types (`content.disabled_types`, a stored site setting read
     * at call time, so a change applies at once).
     *
     * @return list<string>
     */
    public function disabledKeys(): array
    {
        return array_values(array_filter((array) config('hata.content.disabled_types', []), is_string(...)));
    }

    /**
     * Whether the type is registered and switched on. A type that is off keeps its records, permissions and
     * reserved base, but has no admin pages and no public addresses.
     */
    public function isActive(string $key): bool
    {
        $type = $this->find($key);

        if ($type === null) {
            return false;
        }

        // A taxonomy has no switch of its own: it is on while a type it classifies is.
        if ($type->isTaxonomy()) {
            foreach ($type->taxonomyOf() as $classified) {
                if ($this->isActive($classified)) {
                    return true;
                }
            }

            return false;
        }

        return $type->required() || ! in_array($key, $this->disabledKeys(), true);
    }

    /**
     * The types that are switched on, in registration order.
     *
     * @return array<string, ContentType>
     */
    public function active(): array
    {
        return array_filter($this->types, fn (ContentType $type): bool => $this->isActive($type->key()));
    }

    /**
     * The active types with public addresses (every type but the block types), in registration order.
     *
     * @return list<ContentType>
     */
    public function routable(): array
    {
        return array_values(array_filter($this->active(), fn (ContentType $type): bool => $type->routable()));
    }

    /**
     * Every registered type with public addresses, switched on or off, in registration order: what stored links and
     * placement rules may name, so switching a type off never makes them unsavable or drops them (decision 68: the
     * type's data stays). What is offered to choose from is routable().
     *
     * @return list<ContentType>
     */
    public function registeredRoutable(): array
    {
        return array_values(array_filter($this->types, fn (ContentType $type): bool => $type->routable()));
    }

    /**
     * The active block types, in registration order.
     *
     * @return list<BlockType>
     */
    public function blocks(): array
    {
        return array_values(array_filter($this->active(), fn (ContentType $type): bool => $type instanceof BlockType));
    }

    /**
     * Checks that every registered type's base (its public address's) is one slug in every language of the catalogue. Not part of
     * `register()`: it is about 130 calls per type, and the registry is built on every request, while a wrong base is
     * a developer's mistake that `hata:content-type`, `hata:content-check` and the test suite catch.
     *
     * @throws InvalidArgumentException
     */
    public function assertValidBases(): void
    {
        $locales = app(LanguageCatalog::class)->codes();

        foreach ($this->types as $type) {
            $address = $type->publicAddress();

            foreach ($locales as $locale) {
                $type->assertValidBase($locale, $address);
            }
        }
    }

    /**
     * The taxonomies whose terms a record of the type can be filed under, in registration order.
     *
     * @return array<string, ContentType>
     */
    public function taxonomiesOf(string $key): array
    {
        return array_filter($this->types, fn (ContentType $type): bool => in_array($key, $type->taxonomyOf(), true));
    }

    /**
     * The home page's type (`hata.content.home`), or null when the site has it off. In memory.
     */
    public function home(): ?HomeType
    {
        $type = $this->types[HomeType::KEY] ?? null;

        return $type instanceof HomeType ? $type : null;
    }

    public function find(string $key): ?ContentType
    {
        return $this->types[$key] ?? null;
    }

    public function get(string $key): ContentType
    {
        return $this->find($key) ?? throw new InvalidArgumentException("Unknown content type [{$key}].");
    }

    /**
     * An alternation of the type keys for a route constraint, e.g. "pages|posts". Matches nothing
     * when no type is registered.
     */
    public function pattern(): string
    {
        if ($this->types === []) {
            return '(?!)';
        }

        return implode('|', array_map(preg_quote(...), array_keys($this->types)));
    }
}
