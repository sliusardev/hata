<?php

namespace Hata\Exceptions;

use InvalidArgumentException;

/**
 * A mistake in a resource, refused when it is registered (from `config/hata.php` → `resources` or a module's
 * provider), so it shows at once instead of on the first page that uses the resource.
 */
class ResourceRegistrationException extends InvalidArgumentException
{
    public static function unknownModel(string $resource, string $model): self
    {
        return new self("The model [{$model}] of the resource [{$resource}] does not exist or is not an Eloquent model.");
    }

    public static function keyTaken(string $key): self
    {
        return new self("The resource key [{$key}] is already taken by another resource or a permission group.");
    }

    public static function invalidKey(string $key): self
    {
        return new self("Invalid resource key [{$key}]: use lowercase letters, digits and hyphens.");
    }

    public static function keyNotInteger(string $key, string $model): self
    {
        return new self("The model [{$model}] of the resource [{$key}] must have an auto-incrementing integer key.");
    }

    public static function softDeletes(string $key, string $model): self
    {
        return new self("The model [{$model}] of the resource [{$key}] uses SoftDeletes, which resources do not support yet.");
    }
}
