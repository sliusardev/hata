<?php

use App\Models\User;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Support\Admin\Lists\TableFilter;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('admin')->create(['name' => 'Chief', 'email' => 'chief@example.com']));
});

function stockFilter(array $overrides = []): TableFilter
{
    return new TableFilter(...[
        'key' => 'stock',
        'label' => 'Stock',
        'options' => fn () => ['out' => 'Out of stock', 'in' => 'In stock'],
        'apply' => fn ($query, string $value) => $query->where('title', $value === 'out' ? 'like' : 'not like', 'Out%'),
        ...$overrides,
    ]);
}

function filterEntries(): void
{
    Entry::factory()->published()->create(['type' => 'pages', 'title' => 'Out one', 'slug' => 'out-one', 'path' => 'out-one']);
    Entry::factory()->published()->create(['type' => 'pages', 'title' => 'Fine one', 'slug' => 'fine-one', 'path' => 'fine-one']);
}

test('a registered filter narrows the content list and is in the query string', function () {
    Hata::filters('content.pages')->add(stockFilter());
    filterEntries();

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])->set('filters.stock', 'out');

    expect($component->instance()->records->pluck('title')->all())->toBe(['Out one'])
        ->and($component->html())->toContain('Stock')->toContain('Out of stock');

    Livewire::withQueryParams(['filter' => ['stock' => 'in']])->test('hata::admin.resources.index', ['resource' => 'pages'])
        ->assertSet('filters', ['stock' => 'in']);
});

test('a value that is not among the options is ignored and apply is never called', function () {
    $called = false;
    Hata::filters('content.pages')->add(stockFilter(['apply' => function () use (&$called) {
        $called = true;
    }]));
    filterEntries();

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])->set('filters.stock', 'bogus');

    expect($component->instance()->records->total())->toBe(2)->and($called)->toBeFalse();
});

test('clearing the filters empties a registered one', function () {
    Hata::filters('content.pages')->add(stockFilter());
    filterEntries();

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])->set('filters.stock', 'out');
    expect($component->instance()->isFiltered())->toBeTrue();

    $component->call('clearFilters')->assertSet('filters', []);
});

test('a filter hidden by permission is ignored even when it is in the url', function () {
    Hata::filters('content.pages')->add(stockFilter(['permission' => 'roles.edit']));
    filterEntries();
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'pages.view'])->create());

    $component = Livewire::withQueryParams(['filter' => ['stock' => 'out']])->test('hata::admin.resources.index', ['resource' => 'pages']);

    expect($component->instance()->records->total())->toBe(2)->and($component->html())->not->toContain('Out of stock');
});

test('the users list filter works the same', function () {
    Hata::filters('resources.users')->add(new TableFilter(
        key: 'mail',
        label: 'Mail',
        options: fn () => ['x' => 'X mail'],
        apply: fn ($query, string $value) => $query->where('email', 'like', 'x%'),
    ));
    User::factory()->create(['name' => 'Xavier', 'email' => 'x@example.com']);

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->set('filters.mail', 'x');
    expect($component->instance()->records->pluck('name')->all())->toBe(['Xavier'])->and($component->html())->toContain('X mail');

    $component->set('filters.mail', 'nope');
    expect($component->instance()->records->total())->toBe(2);

    $component->set('filters.mail', 'x')->call('clearFilters')->assertSet('filters', []);
});

test('a filter hidden in a tab by visibleIn is not applied there', function () {
    Hata::filters('content.pages')->add(stockFilter(['visibleIn' => fn ($context) => ! $context->isTrash()]));
    filterEntries();

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])->set('filters.stock', 'out')->set('activeTab', 'trash');

    expect($component->html())->not->toContain('Out of stock');
});

test('lists without a registered filter draw none', function () {
    expect(Livewire::test('hata::admin.resources.index', ['resource' => 'makers'])->html())->not->toContain('wire:model.live="filters.');
});

test('a registered filter holding one of its values turns the tree indent off', function () {
    Hata::filters('content.pages')->add(stockFilter(['apply' => fn ($query, string $value) => $query->where('title', 'Child')]));
    $parent = Entry::factory()->published()->create(['type' => 'pages', 'title' => 'Parent', 'slug' => 'parent', 'path' => 'parent']);
    Entry::factory()->published()->create(['type' => 'pages', 'title' => 'Child', 'slug' => 'child', 'path' => 'parent/child', 'parent_id' => $parent->id]);

    $component = Livewire::test('hata::admin.resources.index', ['resource' => 'pages']);
    expect($component->html())->toContain('data-depth="1"');

    $component->set('filters.stock', 'bogus');
    expect($component->html())->toContain('data-depth="1"');

    $component->set('filters.stock', 'out');
    expect($component->instance()->records->pluck('title')->all())->toBe(['Child'])
        ->and($component->html())->not->toContain('data-depth="1"');
});

test('a value of no visible filter, or not among the options, does not count as filtered', function (string $list) {
    // apply narrows nothing: the stock filter's own column is not on users
    Hata::filters($list === 'users' ? 'resources.users' : 'content.pages')->add(stockFilter(['apply' => fn ($query) => $query]));

    $params = ['filter' => ['nope' => 'x', 'stock' => 'bogus']];
    $component = $list === 'users'
        ? Livewire::withQueryParams($params)->test('hata::admin.resources.index', ['resource' => 'users'])
        : Livewire::withQueryParams($params)->test('hata::admin.resources.index', ['resource' => 'pages']);

    expect($component->instance()->isFiltered())->toBeFalse();

    $component->set('filters.stock', 'out');
    expect($component->instance()->isFiltered())->toBeTrue();
})->with(['content', 'users']);

test('forged filter input answers 200 and never reaches apply', function (mixed $filter, string $list) {
    $called = false;
    Hata::filters($list === 'users' ? 'resources.users' : 'content.pages')->add(stockFilter(['apply' => function () use (&$called) {
        $called = true;
    }]));
    filterEntries();

    $component = $list === 'users'
        ? Livewire::withQueryParams(['filter' => $filter])->test('hata::admin.resources.index', ['resource' => 'users'])
        : Livewire::withQueryParams(['filter' => $filter])->test('hata::admin.resources.index', ['resource' => 'pages']);

    $component->assertOk();
    expect($called)->toBeFalse()->and($component->instance()->isFiltered())->toBeFalse();
})->with([
    'a scalar' => ['abc'],
    'a nested array' => [['x' => ['y' => 'z']]],
    'an array for a registered key' => [['stock' => ['out']]],
])->with(['content', 'users']);

test('the empty option of a registered filter names the filter', function () {
    Hata::filters(['content.pages', 'resources.users'])->add(stockFilter());

    Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])->assertSeeHtml('>Stock: all<');
    Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->assertSeeHtml('>Stock: all<');
});
