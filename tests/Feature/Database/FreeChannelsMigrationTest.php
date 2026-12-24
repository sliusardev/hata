<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * The schema changes commit on MySQL, so each test puts back what it made.
 */

function freeChannelsMigration(): object
{
    return require __DIR__.'/../../../database/migrations/2026_12_24_000001_free_channels_from_forms.php';
}

beforeEach(function () {
    freeChannelsMigration()->down();
});

afterEach(function () {
    if (! Schema::hasTable('channel_connections')) {
        freeChannelsMigration()->up();
    }

    foreach (['channel_deliveries', 'inbox_channel_form', 'channel_connections', 'inbox_messages', 'inbox_forms'] as $table) {
        DB::table($table)->delete();
    }

    Permission::query()->delete();
    Role::query()->delete();
    User::query()->delete();
});

it('moves channels and deliveries with their rows', function () {
    $form = DB::table('inbox_forms')->insertGetId(['name' => 'Contact', 'code' => 'abcdefgh']);
    $message = DB::table('inbox_messages')->insertGetId(['form_id' => $form, 'number' => 1, 'data' => '{}']);
    $channel = DB::table('inbox_channels')->insertGetId(['name' => 'Mail', 'type' => 'email', 'settings' => 'secret']);
    DB::table('inbox_channel_form')->insert(['form_id' => $form, 'channel_id' => $channel]);
    DB::table('inbox_deliveries')->insert([
        ['message_id' => $message, 'channel_id' => $channel, 'channel_name' => 'Mail', 'type' => 'email', 'target' => 'a@example.com', 'status' => 'failed', 'attempts' => 6, 'error' => 'hata::inbox.errors.mail', 'next_attempt_at' => null],
        ['message_id' => $message, 'channel_id' => null, 'channel_name' => 'Gone', 'type' => 'slack', 'target' => null, 'status' => 'pending', 'attempts' => 1, 'error' => null, 'next_attempt_at' => '2026-12-24 10:00:00'],
    ]);

    freeChannelsMigration()->up();

    expect(Schema::hasTable('inbox_deliveries'))->toBeFalse()
        ->and(Schema::hasTable('inbox_channels'))->toBeFalse()
        ->and(DB::table('channel_connections')->sole())->id->toBe($channel)->settings->toBe('secret')
        ->and(DB::table('inbox_channel_form')->sole()->channel_id)->toBe($channel);

    [$failed, $waiting] = DB::table('channel_deliveries')->orderBy('id')->get()->all();

    expect($failed)->subject_type->toBe('inbox_message')->subject_id->toBe($message)->channel_id->toBe($channel)
        ->status->toBe('failed')->attempts->toBe(6)->target->toBe('a@example.com')->outgoing->toBeNull()
        ->and($waiting)->channel_id->toBeNull()->channel_name->toBe('Gone')->next_attempt_at->toStartWith('2026-12-24 10:00:00');

    // the keys still hold, and new rows get new ids
    DB::table('channel_connections')->delete();
    expect(DB::table('inbox_channel_form')->count())->toBe(0)
        ->and(DB::table('channel_deliveries')->whereNotNull('channel_id')->count())->toBe(0)
        ->and(DB::table('channel_deliveries')->insertGetId(['subject_type' => 'x', 'subject_id' => 1, 'type' => 'email']))->toBeGreaterThan($waiting->id);
});

it('renames the permissions and keeps the roles', function (bool $exists) {
    $old = Permission::create(['name' => 'form-channels.edit', 'guard_name' => 'web']);
    $manager = Role::create(['name' => 'manager', 'guard_name' => 'web']);
    $both = Role::create(['name' => 'both', 'guard_name' => 'web']);
    $user = User::factory()->create();
    $manager->givePermissionTo($old);
    $both->givePermissionTo($old);
    $user->givePermissionTo($old);

    if ($exists) {
        $both->givePermissionTo(Permission::create(['name' => 'channels.edit', 'guard_name' => 'web']));
    }

    freeChannelsMigration()->up();

    expect(Permission::query()->pluck('name')->all())->toBe(['channels.edit'])
        ->and($manager->fresh()->hasPermissionTo('channels.edit'))->toBeTrue()
        ->and($both->fresh()->permissions)->toHaveCount(1)
        ->and($user->fresh()->hasDirectPermission('channels.edit'))->toBeTrue();
})->with(['renamed' => false, 'joined to the one that is there' => true]);
