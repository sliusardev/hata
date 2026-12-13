<?php

namespace Hata\Exceptions;

use Hata\Resources\Resource;
use Hata\Resources\Resources;
use InvalidArgumentException;

/**
 * A mistake in a resource, refused when it is registered (from `config/hata.php` → `resources` or a module's
 * provider), so it shows at once instead of on the first page that uses the resource. A related list
 * (a relationship `Repeater`'s `asList()`) needs the related model's resource, which may register later, so it is refused when its
 * resource is first found (`Resources::find()`), before any of its pages draws.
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

    /**
     * A core resource whose model (the site's user model for `users`) has no auto-incrementing integer key: its pages
     * address a record by an integer id (`<admin>/<key>/{record}/edit`).
     */
    public static function coreKeyNotInteger(Resource $resource, string $model): self
    {
        $key = $resource->key();

        return new self("The core resource [{$key}] (".$resource::class.", config hata.{$key}.resource) edits the model [{$model}], which has no auto-incrementing integer key: Hata's {$key} pages address a record by an integer id (<admin>/{$key}/{id}/edit). Give the model an auto-incrementing integer key.");
    }

    /**
     * A `shared()` field on a resource whose model has no record per language.
     */
    public static function sharedWithoutTranslations(Resource $resource, string $field): self
    {
        return new self("The field [{$field}] of the resource [{$resource->key()}] is shared(), but its model [".$resource::getModel().'] has no translations: add the Translatable trait and $table->translatable(), or remove shared().');
    }

    /**
     * A `shared()` relationship `Select` whose related model has a record per language.
     *
     * @param  class-string  $related
     */
    public static function sharedTranslatableRelation(Resource $resource, string $field, string $related): self
    {
        return new self("The field [{$field}] of the resource [{$resource->key()}] is shared(), but it chooses a record of [{$related}], which has a record per language: each translation points at the record of its own language. Remove shared().");
    }

    /**
     * A `shared()` field that holds rows (a `Repeater`, with or without `relationship()`).
     */
    public static function sharedRows(Resource $resource, string $field): self
    {
        return new self("The field [{$field}] of the resource [{$resource->key()}] is shared(), but its rows belong to each translation. Remove shared().");
    }

    public static function mixedSharedColumn(Resource $resource, string $column): self
    {
        return new self("The JSON column [{$column}] of the resource [{$resource->key()}] holds both shared() fields and fields of each translation. A shared column is written to every translation whole: make every field in it shared(), or keep the others in a column of their own.");
    }

    public static function notSearchable(Resource $resource, string $hint): self
    {
        return new self("The resource [{$resource->key()}] has a searchable column or field, but its model [".$resource::getModel()."] is not searchable. {$hint}.");
    }

    public static function relationNotSortable(Resource $resource, string $column): self
    {
        return new self("The column [{$column}] of the resource [{$resource->key()}] reads a related row, which cannot be sorted: remove its sortable().");
    }

    /**
     * A field declared with what a resource's form does not apply (`Field::problemIn()`'s sentence).
     */
    public static function methodNotApplicable(Resource $resource, string $field, string $problem): self
    {
        return new self("The field [{$field}] of the resource [{$resource->key()}] {$problem}");
    }

    public static function pageNotReplaceable(Resource $resource, string $page): self
    {
        return new self("The resource [{$resource->key()}] replaces the page [{$page}]: getPages() names a Livewire component for index, create or edit only.");
    }

    public static function pageWithoutComponent(Resource $resource, string $page): self
    {
        return new self("The resource [{$resource->key()}] replaces its [{$page}] page without a component: getPages() must name a Livewire component for it.");
    }

    /**
     * A mistake in the resource's public pages (`publicAddress()`, `getPublicPages()`), told as the rest of the sentence.
     */
    public static function publicPages(Resource $resource, string $problem): self
    {
        return new self("The public pages of the resource [{$resource->key()}] cannot be registered: {$problem}");
    }

    /**
     * A second resource with public pages on a model that already has one: a record has one address, and the
     * model's hooks keep it in the first resource's address space.
     */
    public static function modelAlreadyPublic(Resource $resource, Resource $public): self
    {
        return new self("The resource [{$resource->key()}] cannot have public pages: its model [".$resource::getModel()."] already has them through the resource [{$public->key()}], and a record has one address. Give one of them no publicAddress().");
    }

    /**
     * Replaced public pages (`getPublicPages()`) on a resource whose records have no public address.
     */
    public static function publicPagesWithoutAddress(Resource $resource): self
    {
        return new self("The resource [{$resource->key()}] replaces public pages in getPublicPages(), but it has no publicAddress(): its records have no public pages to replace. Add publicAddress(), or remove getPublicPages().");
    }

    public static function rowsNotSupported(Resource $resource, string $relation, string $problem): self
    {
        return new self("The rows of [{$relation}] in the resource [{$resource->key()}] cannot be edited: {$problem}.");
    }

    public static function relatedListWithoutResource(Resource $resource, string $relation, string $model): self
    {
        return new self("The related list [{$relation}] of the resource [{$resource->key()}] needs a resource of its model [{$model}]: register one, or edit the rows in the form (remove asList()).");
    }

    public static function relatedListWithoutRelation(Resource $resource, string $relation, string $problem): self
    {
        return new self("The related list [{$relation}] of the resource [{$resource->key()}] cannot be drawn: {$problem}");
    }

    public static function ownRowAction(Resource $resource, string $name): self
    {
        return new self("The record action [{$name}] of the resource [{$resource->key()}] has the name of one of Hata's own row actions (".implode(', ', Resources::OWN_ROW_ACTIONS)."): give it another name, or change Hata's with Hata::rowActions('{$resource->target()}')->modify().");
    }
}
