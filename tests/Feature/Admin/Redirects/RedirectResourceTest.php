<?php

use App\Models\User;
use Hata\Models\Entry;
use Hata\Models\UrlRedirect;
use Hata\Redirects\PastedList;
use Hata\Testing\AssertsListQueries;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
});

function redirectsUser(array $permissions = ['redirects.view', 'redirects.create', 'redirects.edit', 'redirects.delete']): User
{
    $user = User::factory()->withPermissions(['admin.access', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

function redirectsList(): Testable
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'redirects']);
}

function newRedirect(string $source, string $target): Testable
{
    return Livewire::test('hata::admin.resources.create', ['resource' => 'redirects'])->set('data.source', $source)->set('data.target', $target)->call('save');
}

it('is for its own permissions, which the admin has and the editor has not', function () {
    $this->actingAs(User::factory()->withRole('editor')->create())->get('/admin/redirects')->assertForbidden();
    $this->actingAs(User::factory()->withRole('admin')->create())->get('/admin/redirects')->assertOk()->assertSee(__('hata::redirects.empty.heading'));

    redirectsUser(['redirects.view']);
    $this->get('/admin/redirects/create')->assertForbidden();
    redirectsList()->assertDontSee(__('hata::redirects.paste.action'));
});

it('adds one that works at once', function () {
    redirectsUser();
    newRedirect('http://localhost/old/?b=2&a=1', '/new')->assertHasNoErrors();

    expect(UrlRedirect::query()->sole()->only(['source', 'target', 'status', 'is_active']))->toBe(['source' => '/old?a=1&b=2', 'target' => '/new', 'status' => 301, 'is_active' => true]);
    $this->get('/old?a=1&b=2')->assertRedirect('/new');
});

it('says on the field what is wrong', function (string $source, string $target, string $field, string $problem) {
    redirectsUser();
    UrlRedirect::create(['source' => '/have', 'target' => '/there']);

    newRedirect($source, $target)->assertHasErrors("data.{$field}")->assertSee(__("hata::redirects.problems.{$problem}"));
    expect(UrlRedirect::count())->toBe(1);
})->with([
    ['/have/', '/x', 'source', 'repeated'],
    ['https://other.example/x', '/x', 'source', 'other_site'],
    ['/x', '//evil.com', 'target', 'target_invalid'],
    ['/x', '/x', 'target', 'same'],
    ['/there', '/have', 'target', 'loop'],
]);

it('edits one, and the redirects that led to its old address follow', function () {
    redirectsUser();
    $first = UrlRedirect::create(['source' => '/a', 'target' => '/b']);
    $second = UrlRedirect::create(['source' => '/x', 'target' => '/y']);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'redirects', 'record' => $second->id])
        ->assertSet('data.status', '301')
        ->set('data.source', '/b')->set('data.status', '302')->call('save')->assertHasNoErrors();

    expect($first->refresh()->target)->toBe('/y')->and($second->refresh()->status)->toBe(302);
});

it('warns when a page opens at the old address, and stores it', function (string $source, bool $warns) {
    redirectsUser();
    Entry::factory()->page()->published()->create(['slug' => 'about', 'path' => 'about']);
    Entry::factory()->page()->create(['slug' => 'draft', 'path' => 'draft']);

    $page = newRedirect($source, '/new')->assertHasNoErrors();

    $warning = toastOf('warning', __('hata::redirects.opens.title'));
    $warns ? $page->assertNotified($warning) : $page->assertNotNotified($warning);
    expect(UrlRedirect::count())->toBe(1);
})->with([['/about', true], ['/', true], ['/login', true], ['/admin/x', true], ['/draft', false], ['/old.html', false]]);

it('adds a pasted list after showing what becomes of it', function () {
    redirectsUser();
    UrlRedirect::create(['source' => '/have', 'target' => '/new']);
    $text = "/one.html\t/one\n/two.html, /two\n\n/have → /new\n/bad";

    $list = redirectsList()->call('mountAction', 'paste', [], ['placement' => 'header'])
        ->set('mountedActionsData.0.pairs', $text)
        ->assertDontSeeHtml('redirects-preview')
        ->assertSeeHtml(['rows="12"', 'md:w-[48rem] md:max-w-full'])
        ->call('mountedActionStep', 1)
        ->assertSeeHtml('redirects-preview')
        ->assertSee([__('hata::redirects.paste.states.added').': 2', __('hata::redirects.paste.states.repeated').': 1', __('hata::redirects.paste.states.wrong').': 1', __('hata::redirects.problems.target_empty')]);
    expect(UrlRedirect::count())->toBe(1);

    $list->call('callMountedAction')->assertHasNoErrors()->assertSet('mountedActions', []);
    expect(UrlRedirect::query()->pluck('target', 'source')->all())->toBe(['/have' => '/new', '/one.html' => '/one', '/two.html' => '/two']);
});

it('refuses a list that is too long and one without permission', function () {
    redirectsUser();
    redirectsList()->call('mountAction', 'paste', [], ['placement' => 'header'])
        ->set('mountedActionsData.0.pairs', implode("\n", array_map(fn (int $n): string => "/a{$n} /b", range(1, 5001))))
        ->call('mountedActionStep', 1)
        ->assertSee(__('hata::redirects.paste.too_many', ['max' => 5000]));

    redirectsUser(['redirects.view']);
    redirectsList()->call('mountAction', 'paste', [], ['placement' => 'header'])->assertForbidden();
});

it('reads a line however its addresses are parted', function (string $line, array $pair) {
    expect(PastedList::pairs($line))->toBe([$pair]);
})->with([
    ["/a\t/b", ['/a', '/b']],
    ['/a → /b', ['/a', '/b']],
    ['/a->/b', ['/a', '/b']],
    ['/a,/b', ['/a', '/b']],
    ['"/a","/b"', ['/a', '/b']],
    ['/a;https://b.example/c', ['/a', 'https://b.example/c']],
    ['/a,1 /b,2', ['/a,1', '/b,2']],
    ['/a?x=1,2,/b', ['/a?x=1,2', '/b']],
    ['/a, b', ['/a', 'b']],
    ['/a', ['/a', '']],
    ['/хата → /new', ['/хата', '/new']],
    ['/a,/b,301', ['/a', '/b']],
    ['/a;/b;', ['/a', '/b']],
    ['"/a","/b","302"', ['/a', '/b']],
    ["/a\t/b\t301", ['/a', '/b']],
]);

it('lists the ones never used in a tab, with a fixed number of queries', function () {
    redirectsUser();
    UrlRedirect::create(['source' => '/used', 'target' => '/new'])->countHit();
    UrlRedirect::create(['source' => '/idle', 'target' => '/new']);

    redirectsList()->assertSee(['/used', '/idle'])->set('activeTab', 'unused')->assertSee('/idle')->assertDontSee('/used');

    $number = 0;
    $this->assertListQueriesStable(function (int $count) use (&$number): void {
        foreach (range(1, $count) as $ignored) {
            UrlRedirect::create(['source' => '/more-'.++$number, 'target' => '/new']);
        }
    }, fn () => $this->get('/admin/redirects')->assertOk());
});

it('finds one by either address or its note, one that moved too', function () {
    redirectsUser();
    UrlRedirect::create(['source' => '/Стара', 'target' => '/b', 'note' => 'From a flyer']);
    UrlRedirect::create(['source' => '/other', 'target' => '/x']);
    UrlRedirect::create(['source' => '/b', 'target' => '/final']);

    redirectsList()->set('search', 'СТАР')->assertSee('/Стара')->assertDontSee('/other')
        ->set('search', 'flyer')->assertSee('/Стара')
        ->set('search', '/final')->assertSee('/Стара')->assertDontSee('/other');
});
