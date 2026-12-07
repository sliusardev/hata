<?php

namespace Hata\Resources;

use Hata\Exceptions\ResourceRegistrationException;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

/**
 * The site's resources (its own models with an admin list and form), registered from `config/hata.php` →
 * `resources` by `ResourcesServiceProvider`, or by a module.
 */
class Resources
{
    /**
     * The permission actions every resource gets under its key.
     */
    public const array ACTIONS = ['view', 'create', 'edit', 'delete'];

    /**
     * @var array<string, \Hata\Resources\Resource>
     */
    private array $resources = [];

    public function __construct(private readonly PermissionRegistry $permissions) {}

    /**
     * Adds the resource and registers its permissions under its key, labelled by the site's `permissions` lines.
     * Refuses a key that is not lowercase letters, digits and hyphens, a model that is not an Eloquent model, a
     * model without an auto-incrementing integer key (the list actions and media usages hold integer ids), a model
     * using `SoftDeletes` (no trash for resources yet), and a key another resource or a permission group (`users`,
     * a content type) already has.
     *
     * @throws ResourceRegistrationException
     */
    public function register(Resource $resource): void
    {
        $key = $resource->key();

        if (preg_match('/\A[a-z0-9-]+\z/', $key) !== 1) {
            throw ResourceRegistrationException::invalidKey($key);
        }

        $model = isset($resource::$model) ? $resource::$model : '';

        if (! is_subclass_of($model, Model::class)) {
            throw ResourceRegistrationException::unknownModel($resource::class, $model);
        }

        $instance = new $model;

        if (! $instance->getIncrementing() || ! in_array($instance->getKeyType(), ['int', 'integer'], true)) {
            throw ResourceRegistrationException::keyNotInteger($key, $model);
        }

        if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            throw ResourceRegistrationException::softDeletes($key, $model);
        }

        if (isset($this->resources[$key]) || array_key_exists($key, $this->permissions->groups())) {
            throw ResourceRegistrationException::keyTaken($key);
        }

        $this->resources[$key] = $resource;
        $this->permissions->register($key, self::ACTIONS, 'permissions');
    }

    /**
     * @return array<string, \Hata\Resources\Resource>
     */
    public function all(): array
    {
        return $this->resources;
    }

    public function find(string $key): ?Resource
    {
        return $this->resources[$key] ?? null;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function get(string $key): Resource
    {
        return $this->find($key) ?? throw new InvalidArgumentException("Unknown resource [{$key}].");
    }

    /**
     * An alternation of the resource keys for a route constraint, e.g. "makers|machines". Matches nothing when no
     * resource is registered.
     */
    public function pattern(): string
    {
        if ($this->resources === []) {
            return '(?!)';
        }

        return implode('|', array_map(preg_quote(...), array_keys($this->resources)));
    }

    /**
     * The resource of the model (an instance or its class), if one is registered; the class must match exactly.
     *
     * @param  Model|class-string<Model>  $model
     */
    public function forModel(Model|string $model): ?Resource
    {
        $class = $model instanceof Model ? $model::class : $model;

        foreach ($this->resources as $resource) {
            if ($resource::$model === $class) {
                return $resource;
            }
        }

        return null;
    }
}
