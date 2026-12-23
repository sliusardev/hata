<?php

use App\Models\User;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Pest\Browser\Api\AwaitableWebpage;
use Tests\Fixtures\Resources\CatalogSection;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put(['content_locales' => [['code' => 'en', 'active' => true]], 'content_default_locale' => 'en']);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'ordered-sections.view', 'ordered-sections.edit'])->create());

    foreach (['Alpha', 'Beta', 'Gamma'] as $place => $name) {
        CatalogSection::query()->create(['name' => $name, 'position' => $place + 1, 'locale' => 'en']);
    }
});

function openOrder(): AwaitableWebpage
{
    $page = visit(app(Resources::class)->get('ordered-sections')->getUrl())->assertNoJavaScriptErrors();
    $page->click('[data-test="toolbar-action-reorder"]');
    test()->waitUntil($page, 'document.querySelector("[data-test=reorder-list] [data-sort-handle]") && window.Alpine?.$data(document.querySelector("[data-test=reorder-list] [data-sort-handle]"))?.sorter');

    return $page;
}

function orderRow(string $name): string
{
    return '[data-test="reorder-row-'.CatalogSection::query()->where('name', $name)->value('id').'"]';
}

/**
 * Waits until the page draws the names in this order, and gives the stored order.
 *
 * @param  list<string>  $names
 * @return list<string>
 */
function orderSettles(AwaitableWebpage $page, array $names): array
{
    test()->waitUntil($page, 'Array.from(document.querySelectorAll("[data-test=reorder-list] [data-sort-title]")).map((title) => title.textContent.trim()).join() === '.json_encode(implode(',', $names)));

    return CatalogSection::query()->orderBy('position')->pluck('name')->all();
}

it('drags a record to another place and saves it at once', function () {
    $page = openOrder();
    $this->dragTo($page, orderRow('Gamma').' [data-sort-handle]', orderRow('Alpha'), 60, 3);

    expect(orderSettles($page, ['Gamma', 'Alpha', 'Beta']))->toBe(['Gamma', 'Alpha', 'Beta']);
});

it('moves a record by the keyboard and by the arrows, and goes back to the list', function () {
    $page = openOrder();

    $page->keys(orderRow('Alpha').' [data-sort-handle]', ['ArrowDown', 'Enter']);
    expect(orderSettles($page, ['Beta', 'Alpha', 'Gamma']))->toBe(['Beta', 'Alpha', 'Gamma']);

    $page->click('[data-test="reorder-up-'.CatalogSection::query()->where('name', 'Gamma')->value('id').'"]');
    expect(orderSettles($page, ['Beta', 'Gamma', 'Alpha']))->toBe(['Beta', 'Gamma', 'Alpha']);

    $page->click('[data-test="reorder-done"]');
    $this->waitUntil($page, 'document.querySelector("[data-test=list-table]") !== null');
});
