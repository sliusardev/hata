<?php

namespace Hata\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Writes the public address of a record that `SaveRecord` saves (`Resource::addressWriter()`): `ResourcePaths` for a
 * resource with public pages, `EntryPaths` for a content type until content's addresses move onto the resource
 * address engine (6b). Each step runs inside the save's transaction; a refusal is a `ValidationException` keyed
 * `slug`, `locale` or by the parent's foreign key, which `SaveRecord` puts on the Address card or the field.
 */
interface RecordAddress
{
    /**
     * Before anything is written: locks the record's row and its parent's (with `$withGroup`, every row of its
     * translation group too, for a save that writes shared values to them) and checks they are as the form saw them.
     *
     * @throws ValidationException
     */
    public function lockForSave(Resource $resource, Model $record, bool $withGroup = false): void;

    /**
     * After the record's values are filled and before it is stored: the slug checks and the path build.
     *
     * @throws ValidationException
     */
    public function beforeSave(Resource $resource, Model $record): void;

    /**
     * After the record is stored, inside the same transaction: what follows a new path (the records below it, the
     * redirects).
     */
    public function afterSave(Resource $resource, Model $record): void;

    /**
     * The Address card's prefix: the path in front of the record's slug in the language (`/`, the language's prefix,
     * the base, the parent's path, each followed by `/`), or null when the record has no address in that language.
     */
    public function prefix(Resource $resource, Model $record, string $locale): ?string;

    /**
     * The prefix of a record at the top in the language (`/`, the language's prefix, the base, each followed by `/`),
     * or null when the resource has no pages in that language. In memory.
     */
    public function root(Resource $resource, string $locale): ?string;

    /**
     * The columns of the unique index that holds the record's path, in their order (`['locale', 'path']`): a save that
     * loses a race for a path to another save (the index refusing the write) is told from another refusal by it, with
     * no query. In memory.
     *
     * @return list<string>
     */
    public function pathIndex(Resource $resource): array;

    /**
     * The foreign keys that file the record under a parent, in the order they win. In memory.
     *
     * @return list<string>
     */
    public function parentKeys(Resource $resource, Model $record): array;

    /**
     * The relation that files the record under a parent now, or null at the top. In memory.
     */
    public function parentRelation(Resource $resource, Model $record): ?string;
}
