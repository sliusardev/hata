<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use WeakMap;

/**
 * A site's model over data that is not in its database: the offices of `offices.json`, loaded into the table
 * `offices` of an in-memory SQLite connection of its own (`fixture_memory`), whatever the site's default connection.
 * The table is made and filled the first time the model asks for its connection (not when it is merely made, so
 * registering the resource costs nothing), and again for a new connection object: a new application or a purged
 * connection starts an empty in-memory database. Nothing of it runs on the default connection, so the suite's
 * transaction around a test (SQLite, MySQL or PostgreSQL) never covers it.
 *
 * @property int $id
 * @property string $city
 * @property string $address
 * @property string $phone
 */
class Office extends Model
{
    public const string CONNECTION = 'fixture_memory';

    public $timestamps = false;

    protected $connection = self::CONNECTION;

    protected $table = 'offices';

    /**
     * The connections the rows are already loaded into.
     *
     * @var WeakMap<Connection, true>|null
     */
    private static ?WeakMap $loaded = null;

    /**
     * @return Connection
     */
    public function getConnection()
    {
        return static::loadedConnection();
    }

    private static function loadedConnection(): Connection
    {
        if (config('database.connections.'.self::CONNECTION) === null) {
            config(['database.connections.'.self::CONNECTION => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        }

        $connection = DB::connection(self::CONNECTION);
        self::$loaded ??= new WeakMap;

        if (! isset(self::$loaded[$connection])) {
            $connection->getSchemaBuilder()->create('offices', function (Blueprint $table): void {
                $table->id();
                $table->string('city');
                $table->string('address');
                $table->string('phone');
            });

            /** @var list<array<string, mixed>> $rows */
            $rows = json_decode((string) file_get_contents(__DIR__.'/offices.json'), true, flags: JSON_THROW_ON_ERROR);
            $connection->table('offices')->insert($rows);

            self::$loaded[$connection] = true;
        }

        return $connection;
    }
}
