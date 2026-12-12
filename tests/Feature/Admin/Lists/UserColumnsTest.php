<?php

use App\Models\User;
use Hata\Hata;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Testing\AssertsListQueries;
use Livewire\Livewire;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view'])->create(['name' => 'Viewer', 'email' => 'viewer@example.com']));
});

/**
 * The text of the column headers, in order.
 *
 * @return list<string>
 */
function userColumnHeaders(string $html): array
{
    preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $html, $matches);

    return array_values(array_filter(array_map(fn (string $header): string => trim(preg_replace('/\s+/', ' ', strip_tags($header))), $matches[1])));
}

function loginsColumn(array $overrides = []): TableColumn
{
    return new TableColumn(...[
        'key' => 'logins',
        'label' => 'Logins',
        'value' => fn (User $user): string => 'n'.$user->roles_count,
        'with' => fn ($query) => $query->withCount('roles'),
        'sort' => fn ($query, string $direction) => $query->orderBy('roles_count', $direction),
        ...$overrides,
    ]);
}

test('the users list renders its columns from UserResource::table() in order', function () {
    $html = Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html();

    expect(array_slice(userColumnHeaders($html), 0, 5))->toBe([
        __('hata::users.index.columns.user'),
        __('hata::users.index.columns.email'),
        __('hata::users.index.columns.roles'),
        __('hata::users.index.columns.locale'),
        __('hata::users.index.columns.created_at'),
    ]);
});

test('a site hides a Hata column and adds one with its own eager load', function () {
    Hata::columns('resources.users')->remove('locale')->add(loginsColumn());
    User::factory()->withRole('editor')->create(['name' => 'Ed Itor']);

    $html = Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->html();

    expect($html)->toContain('Logins')->toContain('n1')
        ->and($html)->not->toContain(__('hata::users.index.columns.locale'));
});

test('a sortable site column sorts the list and an unknown sort falls back', function () {
    Hata::columns('resources.users')->add(loginsColumn());
    User::factory()->withRole('editor')->create(['name' => 'Ed Itor']);

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->set('sort', 'logins')->set('dir', 'desc');
    expect($component->instance()->records->first()->name)->toBe('Ed Itor');

    $component->set('dir', 'asc');
    expect($component->instance()->records->first()->name)->toBe('Viewer');

    $component->set('sort', 'nope')->set('dir', 'desc');
    expect($component->instance()->records->pluck('id')->all())->toBe(User::query()->orderByDesc('created_at')->orderByDesc('id')->pluck('id')->all());
});

test('a column hidden by permission is neither shown nor loaded nor sortable', function () {
    $loaded = false;
    Hata::columns('resources.users')->add(loginsColumn([
        'permission' => 'roles.edit',
        'with' => function ($query) use (&$loaded) {
            $loaded = true;
            $query->withCount('roles');
        },
    ]));

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->call('sortBy', 'logins');

    expect($component->html())->not->toContain('Logins')
        ->and($loaded)->toBeFalse()
        ->and($component->instance()->sortColumn())->toBe('created_at');
});

test('the users list does not grow in queries with rows', function () {
    Hata::columns('resources.users')->add(loginsColumn());

    $this->assertListQueriesStable(
        fn (int $count) => User::factory()->count($count)->withRole('editor')->create(),
        fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'users']),
    );
});
