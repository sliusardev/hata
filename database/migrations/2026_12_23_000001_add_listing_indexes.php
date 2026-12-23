<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string LISTING = 'entries_listing_index';

    /**
     * The foreign keys nothing else indexes. MySQL and MariaDB index one by themselves, PostgreSQL and SQLite do not:
     * deleting a user, a page or a file would read every row that may name it.
     */
    private const array FOREIGN_KEYS = ['entries' => ['parent_id', 'author_id', 'image_id'], 'media' => ['uploaded_by']];

    /**
     * The content lists' default order (`ContentType::applyDefaultSort()`), the newest change of the records (the
     * dashboard's recent changes, the sitemap's Last-Modified), and the foreign keys above.
     */
    public function up(): void
    {
        $dates = $this->indexesExpressions();

        // MySQL keeps a timestamp's expression in the time zone of the connection that wrote the row, and a connection in
        // another one (a database client) then breaks the index. A dateTime, as `published_at` is, has no zone.
        if ($dates && $this->isMySql()) {
            Schema::table('entries', function (Blueprint $table) {
                $table->dateTime('created_at')->nullable()->change();
            });
        }

        Schema::table('entries', function (Blueprint $table) use ($dates) {
            if ($dates) {
                $table->rawIndex('type, (coalesce(published_at, created_at)) desc, id desc', self::LISTING);
            }

            $table->index('updated_at');
        });

        if (! $this->isMySql()) {
            foreach (self::FOREIGN_KEYS as $name => $columns) {
                Schema::table($name, function (Blueprint $table) use ($columns) {
                    foreach ($columns as $column) {
                        $table->index($column);
                    }
                });
            }
        }
    }

    public function down(): void
    {
        $dates = Schema::hasIndex('entries', self::LISTING);

        if (! $this->isMySql()) {
            foreach (self::FOREIGN_KEYS as $name => $columns) {
                Schema::table($name, function (Blueprint $table) use ($columns) {
                    foreach ($columns as $column) {
                        $table->dropIndex([$column]);
                    }
                });
            }
        }

        Schema::table('entries', function (Blueprint $table) use ($dates) {
            $table->dropIndex(['updated_at']);

            if ($dates) {
                $table->dropIndex(self::LISTING);
            }
        });

        if ($dates && $this->isMySql()) {
            Schema::table('entries', function (Blueprint $table) {
                $table->timestamp('created_at')->nullable()->change();
            });
        }
    }

    /**
     * MariaDB (also when it is reached through the `mysql` driver) and MySQL before 8.0.13 index columns only: their
     * lists sort the rows, as before.
     */
    private function indexesExpressions(): bool
    {
        $connection = DB::connection($this->getConnection());

        return ! $connection instanceof MySqlConnection
            || (! $connection->isMaria() && version_compare($connection->getServerVersion(), '8.0.13', '>='));
    }

    private function isMySql(): bool
    {
        return DB::connection($this->getConnection()) instanceof MySqlConnection;
    }
};
