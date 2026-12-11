<?php

namespace Hata\Resources\Concerns;

use Hata\Actions\Resources\RecordTransaction;
use Hata\Resources\Resources;
use Hata\Support\Resources\ResourcePaths;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * The model of a resource with public pages (`Resource::publicAddress()`): its table has the `slug` and `path`
 * columns of `$table->sluggable()` (after `translatable()` when it has one). `path` is the record's address below
 * its base (`extrusion/extruder-70`); a record without one yet has no page. `Resources::register()` refuses a public
 * resource whose model does not use it.
 *
 * Every Eloquent save keeps the slug and the path in step (`ResourcePaths::saving()`/`saved()`): an empty slug is
 * made from the title, a taken path gets a numeric suffix, and a new path moves every record below it and keeps the
 * old paths as redirects. A delete for good first detaches the record's children (`ResourcePaths::deleting()`). A
 * save outside a transaction runs in one (the model's connection's), so a move is written whole or not at all. A
 * model whose resource is not registered with public pages saves as any other, with no extra query. Two saves that
 * take one path at the same moment: the table's unique index refuses the second with Laravel's
 * `UniqueConstraintViolationException` (the admin's `SaveRecord` shows it as "taken").
 *
 * It overrides `save()` and `delete()`: a model that also uses another trait overriding either gets PHP's trait
 * collision error, to resolve with `insteadof` in the model.
 *
 * @phpstan-require-extends Model
 */
trait HasPublicAddress
{
    public static function bootHasPublicAddress(): void
    {
        static::saving(fn (Model $record) => app(ResourcePaths::class)->saving($record));
        static::saved(fn (Model $record) => app(ResourcePaths::class)->saved($record));
        static::deleting(fn (Model $record) => app(ResourcePaths::class)->deleting($record));
    }

    /**
     * The record's absolute public address (`/<base>/<path>`): in its own language when its resource is translatable,
     * else in `$locale` (the current language by default). No query.
     *
     * @throws LogicException when the model has no registered public resource, or the record no address there
     */
    public function publicUrl(?string $locale = null): string
    {
        $resource = app(ResourcePaths::class)->publicResourceOf($this)
            ?? throw new LogicException('The model ['.static::class.'] has no registered resource with public pages.');

        return app(Resources::class)->publicUrl($resource, $this, $locale);
    }

    /**
     * Eloquent's save, inside a transaction when none is open and the model's resource has public pages: the path
     * of the record and the paths and redirects it moves are written together.
     *
     * @param  array<string, mixed>  $options
     * @return bool
     */
    public function save(array $options = [])
    {
        if ($this->getConnection()->transactionLevel() > 0 || app(ResourcePaths::class)->publicResourceOf($this) === null) {
            return parent::save($options);
        }

        return RecordTransaction::run($this, fn (): bool => parent::save($options));
    }

    /**
     * Eloquent's delete (`forceDelete()` runs it too), inside a transaction when none is open and the model's
     * resource has public pages: the children detached before a delete for good go back when the delete fails.
     *
     * @return bool|null
     */
    public function delete()
    {
        if ($this->getConnection()->transactionLevel() > 0 || app(ResourcePaths::class)->publicResourceOf($this) === null) {
            return parent::delete();
        }

        return RecordTransaction::run($this, fn (): ?bool => parent::delete());
    }
}
