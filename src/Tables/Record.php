<?php

namespace Hata\Tables;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One record of a table whose rows come from an array (`Hata\Pages\Page::records()`): an Eloquent model that is never
 * saved, so every column, filter and action typed `Model` works for an array table as for a database one. Its
 * attributes are the row's array, its key (`key`, also `$record->key`) the row's array key: a string, or an int when
 * every key of the array is one. A page may give its own subclass in `$model` for `$casts` and accessors.
 *
 * It has no table: saving, updating or deleting one, and any query of it (`query()`, `create()`, `destroy()`,
 * `increment()`, `decrement()`: Eloquent would run them on a table named after the class), is a mistake, refused with
 * a `LogicException`.
 */
class Record extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    /**
     * The rows, each wrapped in a `$class` record made by cloning one prototype (a model's constructor is the costly
     * part), its raw attributes the row's and its key the row's array key; the collection is a list in the array's
     * order.
     *
     * @template TRecord of Record
     *
     * @param  array<array-key, array<string, mixed>>  $rows
     * @param  class-string<TRecord>  $class
     * @return Collection<int, TRecord>
     */
    public static function fromArrays(array $rows, string $class = Record::class): Collection
    {
        $prototype = new $class;
        $prototype->setKeyType(array_all($rows, fn (array $row, int|string $key): bool => is_int($key)) ? 'int' : 'string');
        $records = [];

        foreach ($rows as $key => $attributes) {
            $record = clone $prototype;
            $record->setRawAttributes([...$attributes, 'key' => $key], true);
            $record->exists = false;
            $records[] = $record;
        }

        return $prototype->newCollection($records);
    }

    public function save(array $options = []): never
    {
        self::refuse();
    }

    public function update(array $attributes = [], array $options = []): never
    {
        self::refuse();
    }

    public function delete(): never
    {
        self::refuse();
    }

    public function push(): never
    {
        self::refuse();
    }

    public function forceDelete(): never
    {
        self::refuse();
    }

    /**
     * Every query of a model starts here; a record has no table to query.
     */
    protected function newBaseQueryBuilder(): never
    {
        self::refuse();
    }

    private static function refuse(): never
    {
        throw new LogicException('A record of an array table cannot be saved: save it where its data comes from.');
    }
}
