<?php

use App\Models\User;
use Hata\Actions\Resources\ReorderRecords;
use Hata\Exceptions\ProtectedActionException;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\OrderedSectionResource;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    app(Resources::class)->register(new OrderedSectionResource);
});

/**
 * @param  list<string>  $actions
 */
function orderUser(array $actions = ['view', 'edit']): User
{
    $user = User::factory()->withPermissions(['admin.access', ...array_map(fn (string $action): string => "ordered-sections.{$action}", $actions)])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * @param  array<string, mixed>  $more
 */
function orderedSection(string $name, int $position = 0, array $more = []): CatalogSection
{
    /** @var CatalogSection */
    return CatalogSection::query()->create(['name' => $name, 'position' => $position, 'locale' => 'en', ...$more]);
}

/**
 * The names of a language's sections with their numbers, in order, trashed ones included.
 *
 * @return array<string, int>
 */
function sectionOrder(string $locale = 'en'): array
{
    return CatalogSection::withTrashed()->where('locale', $locale)->orderBy('position')->orderBy('id')->pluck('position', 'name')->map(fn (mixed $position): int => (int) $position)->all();
}

function moveSection(User $actor, CatalogSection $section, int $to, string $locale = 'en'): void
{
    app(ReorderRecords::class)->handle($actor, app(Resources::class)->get('ordered-sections'), $locale, $section->id, $to);
}

function orderList(): Testable
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'ordered-sections']);
}

it('moves a record and numbers the list from one', function () {
    [$a, $b, $c] = [orderedSection('A'), orderedSection('B'), orderedSection('C')];
    $user = orderUser();
    CatalogSection::query()->toBase()->update(['updated_at' => '2026-01-01 00:00:00']);

    moveSection($user, $c, 0);
    expect(sectionOrder())->toBe(['C' => 1, 'A' => 2, 'B' => 3]);

    // past an end is that end
    moveSection($user, $c, 99);
    expect(sectionOrder())->toBe(['A' => 1, 'B' => 2, 'C' => 3]);

    moveSection($user, $b, -1);
    expect(sectionOrder())->toBe(['B' => 1, 'A' => 2, 'C' => 3])
        // an order is no change of the records
        ->and($a->fresh()->updated_at->toDateString())->toBe('2026-01-01');
});

it('gives every translation of a record its number, a trashed one too', function () {
    [$a, $b] = [orderedSection('A', 1), orderedSection('B', 2)];
    orderedSection('А', 7, ['locale' => 'uk', 'translation_group' => $a->translation_group]);
    orderedSection('Б', 9, ['locale' => 'uk', 'translation_group' => $b->translation_group])->delete();

    moveSection(orderUser(), $b, 0);

    expect(sectionOrder())->toBe(['B' => 1, 'A' => 2])
        ->and(sectionOrder('uk'))->toBe(['Б' => 1, 'А' => 2]);
});

it('writes only the numbers that change', function () {
    orderedSection('A', 1);
    orderedSection('B', 2);
    $c = orderedSection('C', 3);
    $d = orderedSection('D', 4);
    $user = orderUser();
    $updates = 0;
    DB::listen(function ($query) use (&$updates): void {
        $updates += (int) str_starts_with($query->sql, 'update');
    });

    moveSection($user, $d, 2);

    expect($updates)->toBe(2)->and(sectionOrder())->toBe(['A' => 1, 'B' => 2, 'D' => 3, 'C' => 4]);
});

it('needs edit on every record of the list', function () {
    $a = orderedSection('A', 1);
    $b = orderedSection('B', 2);

    expect(fn () => moveSection(orderUser(['view']), $b, 0))->toThrow(AuthorizationException::class);

    orderedSection('Fixed', 3);
    expect(fn () => moveSection(orderUser(), $b, 0))->toThrow(AuthorizationException::class)
        ->and(sectionOrder())->toBe(['A' => 1, 'B' => 2, 'Fixed' => 3]);
});

it('refuses a record that is not in the list', function (Closure $section) {
    orderedSection('A', 1);
    orderedSection('B', 2);
    $user = orderUser();

    expect(fn () => moveSection($user, $section(), 0))->toThrow(ProtectedActionException::class)
        ->and(CatalogSection::query()->where('name', 'A')->value('position'))->toEqual(1);
})->with([
    'hidden from the user' => [fn () => orderedSection('Hidden')],
    'of another language' => [fn () => orderedSection('Інша', 0, ['locale' => 'uk'])],
    'in the trash' => [fn () => tap(orderedSection('Gone'))->delete()],
]);

it('refuses a list too long to order by hand', function () {
    $last = null;
    foreach (range(1, ReorderRecords::LIMIT + 1) as $number) {
        $last = orderedSection("S{$number}", $number);
    }
    $user = orderUser();

    expect(fn () => moveSection($user, $last, 0))->toThrow(ProtectedActionException::class)
        ->and($last->fresh()->position)->toBe(ReorderRecords::LIMIT + 1);

    orderList()->callAction('reorder', placement: 'toolbar')
        ->assertSeeHtml('data-test="reorder-none"')
        ->assertDontSeeHtml('data-test="reorder-list"');
});

it('opens the order in the page, moves a record there and goes back', function () {
    [$a, $b] = [orderedSection('Alpha', 1), orderedSection('Beta', 2)];
    orderedSection('Бета', 2, ['locale' => 'uk', 'translation_group' => $b->translation_group]);
    orderUser();

    orderList()
        ->assertSeeHtml('data-test="toolbar-action-reorder"')
        ->callAction('reorder', placement: 'toolbar')
        ->assertSet('reordering', true)
        ->assertSet('reorderLocale', 'en')
        ->assertSeeInOrder(['Alpha', 'Beta'])
        ->assertDontSee('Бета')
        ->call('reorderTo', (string) $b->id, 0)
        ->assertSeeInOrder(['Beta', 'Alpha'])
        ->set('reorderLocale', 'uk')
        ->assertSee('Бета')
        ->assertDontSeeHtml('data-test="reorder-row-'.$a->id.'"')
        ->call('stopReordering')
        ->assertSeeHtml('data-test="list-table"');

    expect(sectionOrder())->toBe(['Beta' => 1, 'Alpha' => 2])->and(sectionOrder('uk'))->toBe(['Бета' => 1]);
});

it('offers the order only over a whole list, to a user who may edit', function () {
    orderedSection('Alpha', 1);
    orderedSection('Beta', 2)->delete();
    orderUser();
    $button = 'data-test="toolbar-action-reorder"';

    // a single record has no order
    orderList()->assertDontSeeHtml($button);

    orderedSection('Gamma', 3);
    orderList()->assertSeeHtml($button)->set('filters.locale', 'en')->assertSeeHtml($button);
    orderList()->set('activeTab', 'trash')->assertDontSeeHtml($button);
    orderList()->set('activeTab', 'drafts')->assertDontSeeHtml($button);

    orderUser(['view']);
    orderList()->assertDontSeeHtml($button);
});

it('refuses a forged move from a user who may not edit, and on a list without an order', function () {
    $a = orderedSection('Alpha', 1);
    $b = orderedSection('Beta', 2);
    orderUser(['view']);
    orderList()->set('reorderLocale', 'en')->call('reorderTo', (string) $b->id, 0)->assertForbidden();

    // a tree has an order of its own
    app(Resources::class)->register(new CatalogSectionResource);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'catalog-sections.view', 'catalog-sections.edit'])->create());
    Livewire::test('hata::admin.resources.index', ['resource' => 'catalog-sections'])->call('reorderTo', (string) $b->id, 0)->assertNotFound();

    expect(sectionOrder())->toBe(['Alpha' => 1, 'Beta' => 2]);
});
