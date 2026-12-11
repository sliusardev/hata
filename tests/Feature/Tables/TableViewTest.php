<?php

use App\Models\User;
use Closure as BaseClosure;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Tables\TableView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\Fixtures\Pages\CompanyPage;
use Tests\Fixtures\Pages\OwnViewTablePage;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;

beforeEach(function () {
    seedRolesAndPermissions();
    Hata::pages()->add(OwnViewTablePage::class);
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

/**
 * The opening `<tr>` tag of one row of the table.
 */
function tableViewRow(string $html, string $key): string
{
    $test = strpos($html, "data-test=\"list-row-{$key}\"");
    expect($test)->not->toBeFalse();
    $start = strrpos(substr($html, 0, $test), '<tr');

    return substr($html, $start, strpos($html, '>', $test) - $start + 1);
}

it('serves the page\'s table as a TableView, built on every read', function () {
    $page = Livewire::test(OwnViewTablePage::class)->instance();

    expect($page->table)->toBeInstanceOf(TableView::class)
        ->and($page->table->grid)->toBeNull()
        ->and($page->table->columns)->toHaveCount(1);
});

it('draws the table where a page\'s own view prints {{ $this->table }}: rows, filters, inline actions and the dialog', function () {
    $html = Livewire::test(OwnViewTablePage::class)->html();

    expect($html)->toContain('data-test="own-view-table"')
        ->toContain('data-test="list-table"')
        ->toContain('data-test="list-row-aurora"')
        ->toContain('data-test="list-row-birch"')
        ->toContain('data-test="list-filter-kind"')
        ->toContain('data-test="row-action-activate-aurora"')
        ->toContain('data-test="row-action-modal"');
});

it('filters the rows and runs the confirmed action from a page\'s own view', function () {
    $component = Livewire::test(OwnViewTablePage::class)->set('filters.kind', 'plugin');

    expect($component->html())->toContain('data-test="list-row-birch"')
        ->not->toContain('data-test="list-row-aurora"');

    $component->call('confirmRowAction', 'activate', 'birch')
        ->assertSet('showRowActionModal', true)
        ->call('runPendingRowAction')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => $params['slots']['text'] === 'Activated Birch');
});

it('adds recordClasses() to the row of the matching record only, read for the live page', function () {
    $component = Livewire::test(OwnViewTablePage::class);
    $html = $component->html();

    expect(tableViewRow($html, 'aurora'))->toContain('ring-2 ring-accent')
        ->and(tableViewRow($html, 'birch'))->not->toContain('ring-2');

    $html = $component->set('highlighted', 'birch')->html();

    expect(tableViewRow($html, 'birch'))->toContain('ring-2 ring-accent')
        ->and(tableViewRow($html, 'aurora'))->not->toContain('ring-2');
});

it('draws the default view of a page with columns through the same renderer', function () {
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'reports.view'])->create());

    expect(Livewire::test(ReportsPage::class)->html())->toContain('data-test="list-table"');
});

it('adds a resource\'s recordClasses() to its list\'s rows', function () {
    $resource = new class extends NoteResource
    {
        public function key(): string
        {
            return 'notes';
        }

        public function recordClasses(): ?BaseClosure
        {
            return fn (Model $record): ?string => $record->getAttribute('title') === 'Urgent' ? 'bg-red-50' : null;
        }
    };
    app(Resources::class)->register($resource);
    Cache::put('resources.prune_trash.notes', true, now()->addHour());
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'notes.view', 'notes.edit', 'notes.delete'])->create());
    $urgent = Note::query()->create(['title' => 'Urgent']);
    $calm = Note::query()->create(['title' => 'Calm']);

    $html = Livewire::test('hata::admin.resources.index', ['resource' => 'notes'])->html();

    expect(tableViewRow($html, (string) $urgent->id))->toContain('bg-red-50')
        ->and(tableViewRow($html, (string) $calm->id))->not->toContain('bg-red-50');
});

it('refuses $this->table on a page whose table has no columns', function () {
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'company.view'])->create());
    $page = Livewire::test(CompanyPage::class)->instance();

    expect(fn () => $page->table)->toThrow(LogicException::class, 'The page [company] has no table');
});
