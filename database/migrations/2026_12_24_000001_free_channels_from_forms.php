<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const array ACTIONS = ['view', 'create', 'edit', 'delete'];

    /**
     * The channels and their deliveries belong to no module any more: a delivery points at any record, and the
     * permissions lose the forms' name. The roles and users keep what they had.
     */
    public function up(): void
    {
        Schema::rename('inbox_channels', 'channel_connections');

        Schema::create('channel_deliveries', function (Blueprint $table) {
            $table->id();
            // What it tells of; its model deletes its deliveries (`HasDeliveries`).
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            // The key of the message declared in code (`Hata::outbox()`), null for a form's.
            $table->string('outgoing', 64)->nullable();
            $this->deliveryColumns($table, 'channel_connections');

            $table->index(['subject_type', 'subject_id']);
        });

        $this->copy('inbox_deliveries', 'channel_deliveries', ['subject_type' => "'inbox_message'", 'subject_id' => 'message_id']);

        Schema::drop('inbox_deliveries');

        $this->renamePermissions('form-channels', 'channels');
    }

    public function down(): void
    {
        Schema::rename('channel_connections', 'inbox_channels');

        Schema::create('inbox_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->index()->constrained('inbox_messages')->cascadeOnDelete();
            $this->deliveryColumns($table, 'inbox_channels');
        });

        $this->copy('channel_deliveries', 'inbox_deliveries', ['message_id' => 'subject_id'], fn (Builder $query) => $query
            ->where('subject_type', 'inbox_message')
            ->whereIn('subject_id', DB::table('inbox_messages')->select('id')));

        Schema::drop('channel_deliveries');

        $this->renamePermissions('channels', 'form-channels');
    }

    private function deliveryColumns(Blueprint $table, string $channels): void
    {
        $table->foreignId('channel_id')->nullable()->index()->constrained($channels)->nullOnDelete();
        // What the channel was, for when it is deleted.
        $table->string('channel_name')->nullable();
        $table->string('type', 64);
        // Whom it is for, in a channel that sends to people one by one.
        $table->string('person', 64)->nullable();
        $table->string('target', 500)->nullable();
        $table->string('status', 16)->default('pending');
        $table->unsignedSmallInteger('attempts')->default(0);
        $table->timestamp('next_attempt_at')->nullable();
        $table->unsignedSmallInteger('response_code')->nullable();
        $table->string('error', 500)->nullable();
        $table->timestamp('sent_at')->nullable();
        $table->timestamps();

        // What is due now.
        $table->index(['status', 'next_attempt_at']);
    }

    /**
     * The rows in their order, under new ids: nothing refers to a delivery's.
     *
     * @param  array<string, literal-string>  $renamed  the new column => what it is read from, as SQL
     * @param  (Closure(Builder): Builder)|null  $only
     */
    private function copy(string $from, string $to, array $renamed, ?Closure $only = null): void
    {
        $columns = ['channel_id', 'channel_name', 'type', 'person', 'target', 'status', 'attempts', 'next_attempt_at', 'response_code', 'error', 'sent_at', 'created_at', 'updated_at'];
        $query = DB::table($from)->select([...array_map(DB::raw(...), array_values($renamed)), ...$columns])->orderBy('id');

        DB::table($to)->insertUsing([...array_keys($renamed), ...$columns], $only === null ? $query : $only($query));
    }

    /**
     * Where the new name exists already (`hata:permissions-sync` ran first), who had the old one gets it.
     */
    private function renamePermissions(string $from, string $to): void
    {
        $tables = config('permission.table_names');
        $key = config('permission.column_names.permission_pivot_key') ?? 'permission_id';

        foreach (self::ACTIONS as $action) {
            foreach (DB::table($tables['permissions'])->where('name', "{$from}.{$action}")->get() as $old) {
                $new = DB::table($tables['permissions'])->where('name', "{$to}.{$action}")->where('guard_name', $old->guard_name)->value('id');

                if ($new === null) {
                    DB::table($tables['permissions'])->where('id', $old->id)->update(['name' => "{$to}.{$action}"]);

                    continue;
                }

                foreach ([$tables['role_has_permissions'], $tables['model_has_permissions']] as $table) {
                    foreach (DB::table($table)->where($key, $old->id)->get() as $row) {
                        DB::table($table)->insertOrIgnore([...(array) $row, $key => $new]);
                    }

                    DB::table($table)->where($key, $old->id)->delete();
                }

                DB::table($tables['permissions'])->where('id', $old->id)->delete();
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
