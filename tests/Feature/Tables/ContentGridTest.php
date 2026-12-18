<?php

use App\Models\User;
use Hata\Hata;
use Hata\Pages\Page;
use Hata\Resources\Resources;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Settings\SiteSettings;
use Hata\Tables\Columns\Layout\Split;
use Hata\Tables\Columns\Layout\Stack;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\ContentGrid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\Pages\GridPage;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductResource;

beforeEach(function () {
    seedRolesAndPermissions();
    GridPage::$grid = ['md' => 2, 'xl' => 3];
    GridPage::$width = null;
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

/**
 * The markup of one card, from its opening tag to the next card (or the end of the grid).
 */
function gridCard(string $html, string $key): string
{
    $test = strpos($html, "data-test=\"card-{$key}\"");
    expect($test)->not->toBeFalse();
    $start = strrpos(substr($html, 0, $test), '<div');
    $next = strpos($html, 'data-test="card-', $test + 1);

    return substr($html, $start, ($next === false ? strlen($html) : $next) - $start);
}

/**
 * Registers a resource drawn as a card grid.
 */
function gridNotes(): void
{
    app(Resources::class)->register(new class extends NoteResource
    {
        public function key(): string
        {
            return 'notes';
        }

        public function contentGrid(): array|string|null
        {
            return 'cards';
        }
    });
    Cache::put('resources.prune_trash.notes', true, now()->addHour());
}

it('draws a page with contentGrid() as cards, one per record, and no table', function () {
    Hata::pages()->add(GridPage::class);
    $html = Livewire::test(GridPage::class)->html();

    expect($html)->toContain('data-test="list-grid"')
        ->toContain('grid gap-5 grid-cols-1 md:grid-cols-2 xl:grid-cols-3')
        ->toContain('data-test="card-cedar"')
        ->toContain('data-test="card-aurora"')
        ->toContain('data-test="card-birch"')
        ->not->toContain('<table')
        ->not->toContain('data-test="list-row-');
});

it('draws fixed-width cards from the panel config or cardWidth()', function () {
    GridPage::$grid = 'cards';
    Hata::pages()->add(GridPage::class);

    expect(Livewire::test(GridPage::class)->html())->toContain('grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 22rem))');

    GridPage::$width = '18rem';
    config(['hata.panel.card_width' => '30rem']);

    expect(Livewire::test(GridPage::class)->html())->toContain('minmax(min(100%, 18rem), 18rem)');
});

it('draws a card\'s layout: the cover image first, the split, the stack, the text options, the actions and classes', function () {
    Hata::pages()->add(GridPage::class);
    $html = Livewire::test(GridPage::class)->html();
    $aurora = gridCard($html, 'aurora');
    $birch = gridCard($html, 'birch');

    expect($aurora)->toContain('ring-1 ring-accent')
        ->toContain('src="/themes/aurora/screenshot.png"')
        ->toContain('aspect-[3/2] object-cover')
        ->toContain('data-test="layout-split"')
        ->toContain('data-test="layout-stack"')
        ->toContain('font-semibold')
        ->toContain('text-zinc-500')
        ->toContain('data-test="row-action-open-aurora"')
        ->toContain('data-test="record-actions-aurora"')
        ->and(strpos($aurora, 'screenshot.png'))->toBeLessThan(strpos($aurora, 'Aurora'))
        ->and(strpos($aurora, 'Aurora'))->toBeLessThan(strpos($aurora, '>theme</span>'))
        ->and($birch)->not->toContain('ring-accent')
        ->toContain('No screenshot');
});

it('offers the sortable columns only in the grid\'s sort select, and sorts the cards by the address', function () {
    Hata::pages()->add(GridPage::class);
    $html = Livewire::test(GridPage::class)->html();

    preg_match('~<select[^>]*data-test="grid-sort".*?</select>~s', $html, $select);

    expect($select[0] ?? '')->toContain('value="name"')
        ->toContain('value="stars"')
        ->not->toContain('value="kind"')
        ->not->toContain('value="screenshot"');

    $sorted = Livewire::withQueryParams(['sort' => 'name', 'dir' => 'desc'])->test(GridPage::class)->html();

    expect(strpos($sorted, 'data-test="card-cedar"'))->toBeLessThan(strpos($sorted, 'data-test="card-birch"'))
        ->and(strpos($sorted, 'data-test="card-birch"'))->toBeLessThan(strpos($sorted, 'data-test="card-aurora"'))
        ->and($sorted)->toContain('data-test="grid-sort-direction"');
});

it('flips the direction with the toggle and sorts by the chosen column', function () {
    Hata::pages()->add(GridPage::class);

    Livewire::test(GridPage::class)
        ->call('sortBy', 'stars')
        ->assertSet('sort', 'stars')
        ->assertSet('dir', 'asc')
        ->call('sortBy', 'stars')
        ->assertSet('dir', 'desc');
});

it('draws a column a module adds to a grid page after the layout, on its own line', function () {
    Hata::pages()->add(GridPage::class);
    Hata::columns('pages.grid')->add(new TableColumn('origin', 'Origin', fn (Model $record): string => 'from-module-'.$record->getKey()));
    $card = gridCard(Livewire::test(GridPage::class)->html(), 'cedar');

    expect($card)->toContain('from-module-cedar')
        ->and(strpos($card, '>theme</span>'))->toBeLessThan(strpos($card, 'from-module-cedar'));
});

it('refuses layout components on a page without contentGrid() when it registers', function () {
    $page = new class extends Page
    {
        public function key(): string
        {
            return 'flat-layout';
        }

        public function table(): array
        {
            return [Stack::make([TextColumn::make('name')])];
        }

        public function records(): array
        {
            return [];
        }
    };

    expect(fn () => Hata::pages()->add($page::class))->toThrow(InvalidArgumentException::class, 'layout components need contentGrid()')
        ->and(Hata::pages()->find('flat-layout'))->toBeNull();
});

it('refuses a page with a contentGrid() it cannot draw when it registers', function () {
    GridPage::$grid = ['md' => 13];

    expect(fn () => Hata::pages()->add(GridPage::class))->toThrow(InvalidArgumentException::class, 'The page [grid] contentGrid() has [13] columns at md');
});

it('refuses layout components on a resource without contentGrid()', function () {
    $resource = new class extends NoteResource
    {
        public function key(): string
        {
            return 'notes';
        }

        public function table(): array
        {
            return [Split::make([TextColumn::make('title'), TextColumn::make('body')])];
        }
    };

    expect(fn () => app(Resources::class)->register($resource))->toThrow(InvalidArgumentException::class, 'layout components need contentGrid()');
});

it('resolves no grid for a table without contentGrid()', function () {
    expect(ContentGrid::for(new NoteResource))->toBeNull();
});

it('draws a resource\'s cards with a checkbox each, the bulk bar, the linked title and the menu', function () {
    gridNotes();
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'notes.view', 'notes.edit', 'notes.delete'])->create());
    $note = Note::query()->create(['title' => 'Urgent']);

    $html = Livewire::test('hata::admin.resources.index', ['resource' => 'notes'])->html();
    $card = gridCard($html, (string) $note->id);

    expect($html)->toContain('data-test="list-grid"')
        ->toContain('data-test="bulk-bar"')
        ->toContain('data-test="select-all"')
        ->not->toContain('<table')
        ->and($card)->toContain('data-test="select-record-'.$note->id.'"')
        ->toContain('data-test="record-actions-'.$note->id.'"')
        ->toContain('href="'.e(route('admin.resources.edit', ['resource' => 'notes', 'record' => $note->id])).'"');
});

it('lists a resource\'s trashed records as cards in the Trash tab, with "Empty the trash"', function () {
    gridNotes();
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'notes.view', 'notes.edit', 'notes.delete'])->create());
    $kept = Note::query()->create(['title' => 'Kept']);
    $trashed = Note::query()->create(['title' => 'Gone']);
    $trashed->delete();

    $html = Livewire::withQueryParams(['tab' => 'trash'])->test('hata::admin.resources.index', ['resource' => 'notes'])->html();

    expect($html)->toContain('data-test="card-'.$trashed->id.'"')
        ->not->toContain('data-test="card-'.$kept->id.'"')
        ->toContain('data-test="toolbar-action-emptyTrash"');
});

it('draws a translatable resource\'s chips under the card\'s title', function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    app(Resources::class)->register(new class extends ProductResource
    {
        public function key(): string
        {
            return 'products';
        }

        public function contentGrid(): array|string|null
        {
            return ['lg' => 2];
        }
    });
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'products.view', 'products.create', 'products.edit'])->create());
    $drill = Product::query()->create(['name' => 'Drill', 'slug' => 'drill-'.Str::lower(Str::random(4)), 'search_index' => 'drill', 'locale' => 'en']);

    $card = gridCard(Livewire::test('hata::admin.resources.index', ['resource' => 'products'])->html(), (string) $drill->id);

    expect($card)->toContain('data-test="translations-'.$drill->id.'"')
        ->and(strpos($card, 'Drill'))->toBeLessThan(strpos($card, 'data-test="translations-'.$drill->id.'"'));
});
