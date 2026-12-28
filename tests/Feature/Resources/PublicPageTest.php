<?php

use App\Models\User;
use Hata\Enums\EntryStatus;
use Hata\Forms\Components\RichEditor;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Resources\PublicAddress;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Content\DisplayFields;
use Hata\Support\Seo\PageMeta;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Tests\Fixtures\Resources\CatalogItem;
use Tests\Fixtures\Resources\CatalogItemResource;
use Tests\Fixtures\Resources\CatalogPart;
use Tests\Fixtures\Resources\CatalogPartResource;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\Maker;

/**
 * The page a replaced `show` hands the record to (`getPublicPages()`).
 */
class PublicPageTestShowController
{
    public function __invoke(Model $record, string $locale, bool $preview): string
    {
        return "custom {$record->getAttribute('name')} {$locale}".($preview ? ' preview' : '');
    }
}

/**
 * A full-page Livewire component as a replaced `show`, mounted with the record.
 */
#[Layout('hata::layouts.focus')]
class PublicPageTestShowComponent extends Component
{
    public string $name = '';

    public function mount(Model $record, string $locale): void
    {
        $this->name = $record->getAttribute('name').' '.$locale;
    }

    public function render(): string
    {
        return '<div>live {{ $name }}</div>';
    }
}

/**
 * The site's languages: English (the default, unprefixed) and Ukrainian at `/ua`.
 */
function pageLanguages(): void
{
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true, 'prefix' => 'ua']],
        'content_default_locale' => 'en',
    ]);
}

/**
 * Registers the catalogue: the sections, then the items (`$items`, a subclass of the fixture, when given).
 */
function pageCatalog(?CatalogItemResource $items = null): void
{
    pageLanguages();
    app(Resources::class)->register(new CatalogSectionResource);
    app(Resources::class)->register($items ?? new CatalogItemResource);
}

/**
 * The fixture's items resource with its key kept and some hooks of its own.
 *
 * @param  array<string, Closure>  $hooks  method => body
 */
function pageItems(array $hooks): CatalogItemResource
{
    return new class($hooks) extends CatalogItemResource
    {
        /**
         * @param  array<string, Closure>  $hooks
         */
        public function __construct(private readonly array $hooks) {}

        public function key(): string
        {
            return 'catalog-items';
        }

        public function publicPerPage(): int
        {
            return isset($this->hooks['publicPerPage']) ? ($this->hooks['publicPerPage'])() : parent::publicPerPage();
        }

        public function defaultSort(): array
        {
            return ['name', 'asc'];
        }

        public function template(Model $record): ?string
        {
            return isset($this->hooks['template']) ? ($this->hooks['template'])($record) : null;
        }

        public function publicViewData(Model $record): array
        {
            return isset($this->hooks['publicViewData']) ? ($this->hooks['publicViewData'])($record) : [];
        }

        public function publicMeta(Model $record, PageMeta $meta): void
        {
            if (isset($this->hooks['publicMeta'])) {
                ($this->hooks['publicMeta'])($record, $meta);
            }
        }
    };
}

/**
 * @param  array<string, mixed>  $more
 */
function pageSection(string $slug, ?CatalogSection $parent = null, array $more = []): CatalogSection
{
    return CatalogSection::create([
        'name' => ucfirst($slug),
        'slug' => $slug,
        'parent_id' => $parent?->id,
        'locale' => 'en',
        'status' => EntryStatus::Published,
        'published_at' => now()->subMinute(),
        ...$more,
    ]);
}

/**
 * @param  array<string, mixed>  $more
 */
function pageItem(string $slug, ?CatalogSection $section, array $more = []): CatalogItem
{
    return CatalogItem::create([
        'name' => ucfirst($slug),
        'slug' => $slug,
        'section_id' => $section?->id,
        'locale' => 'en',
        'status' => EntryStatus::Published,
        'published_at' => now()->subMinute(),
        ...$more,
    ]);
}

/**
 * A chain of `$depth` sections, each under the one before, the last one returned.
 */
function pageSectionChain(int $depth, string $prefix): CatalogSection
{
    $section = null;

    for ($i = 1; $i <= $depth; $i++) {
        $section = pageSection("{$prefix}-{$i}", $section);
    }

    return $section;
}

it('prints only the named fields', function () {
    pageCatalog();
    $pumps = pageSection('pumps');
    pageItem('blue-pump', $pumps, ['summary' => 'A sturdy pump for wells.', 'secret_cost' => 987.65]);

    $response = $this->get('/catalog/pumps/blue-pump')->assertOk();

    $response->assertSee('data-test="field-summary"', escape: false)
        ->assertSeeText('A sturdy pump for wells.')
        ->assertDontSee('987.65')
        ->assertDontSee('field-secret_cost', escape: false);

    expect(array_column($response->viewData('fields'), 'name'))->toBe(['summary']);
});

it('narrows the records of the record\'s own page alone, and their pager', function () {
    CatalogSectionResource::$filteringUsing = fn (Builder $query): Builder => $query->where('slug', 'like', request()->query('like').'%')->orderByDesc('slug');
    pageCatalog(pageItems(['publicPerPage' => fn (): int => 2]));
    $pumps = pageSection('pumps');
    foreach (['a-1', 'a-2', 'a-3', 'b-1'] as $slug) {
        pageItem($slug, $pumps);
    }

    $response = $this->get('/catalog/pumps?like=a-')->assertOk();

    // its order goes before the resource's own
    expect($response->viewData('records')->pluck('slug')->all())->toBe(['a-3', 'a-2'])
        ->and($response->viewData('records')->total())->toBe(3)
        ->and($response->viewData('records')->nextPageUrl())->toContain('like=a-')
        ->and(resource_records('catalog-items', under: $pumps)->count())->toBe(4);
})->after(fn () => CatalogSectionResource::$filteringUsing = null);

it('gives breadcrumbs root first and lists children and the items under a section', function () {
    pageCatalog(pageItems(['publicPerPage' => fn (): int => 2]));
    $pumps = pageSection('pumps');
    $deep = pageSection('deep', $pumps);
    $wells = pageSection('wells', $deep);
    pageSection('surface', $deep);
    pageSection('hidden', $deep, ['status' => EntryStatus::Draft]);
    pageItem('a-pump', $deep);
    pageItem('b-pump', $deep);
    pageItem('c-pump', $deep);
    pageItem('elsewhere', $wells);

    $response = $this->get('/catalog/pumps/deep')->assertOk();

    expect($response->viewData('ancestors')->pluck('name')->all())->toBe(['Pumps'])
        ->and($response->viewData('breadcrumbs'))->toBe([
            ['label' => app(Resources::class)->get('catalog-sections')->pluralModelLabel(), 'url' => url('/catalog')],
            ['label' => 'Pumps', 'url' => url('/catalog/pumps')],
            ['label' => 'Deep', 'url' => null],
        ])
        ->and($response->viewData('children')->pluck('name')->sort()->values()->all())->toBe(['Surface', 'Wells'])
        ->and($response->viewData('recordsResource')->key())->toBe('catalog-items')
        ->and($response->viewData('records')->pluck('name')->all())->toBe(['A-pump', 'B-pump'])
        ->and($response->viewData('records')->total())->toBe(3);

    $response->assertSee('data-test="breadcrumbs"', escape: false)
        ->assertSee('href="'.url('/catalog/pumps').'"', escape: false)
        ->assertSee('href="'.url('/catalog/pumps/deep/wells').'"', escape: false)
        ->assertSee('href="'.url('/catalog/pumps/deep/a-pump').'"', escape: false)
        ->assertDontSeeText('Hidden')
        ->assertDontSeeText('Elsewhere');

    $second = $this->get('/catalog/pumps/deep?page=2')->assertOk();

    expect($second->viewData('records')->pluck('name')->all())->toBe(['C-pump']);
    $second->assertSee('<link rel="canonical" href="'.url('/catalog/pumps/deep').'?page=2">', escape: false);

    $deeper = $this->get('/catalog/pumps/deep/wells/elsewhere')->assertOk();

    expect($deeper->viewData('ancestors')->pluck('name')->all())->toBe(['Pumps', 'Deep', 'Wells']);
});

it('lists the roots of the tree at the bare base', function () {
    pageCatalog();
    $pumps = pageSection('pumps');
    pageSection('valves');
    pageSection('wells', $pumps);
    pageSection('drafts', more: ['status' => EntryStatus::Draft]);
    pageSection('nasosi', more: ['locale' => 'uk']);

    $response = $this->get('/catalog')->assertOk();

    expect($response->viewData('records')->pluck('name')->sort()->values()->all())->toBe(['Pumps', 'Valves']);
    $response->assertSee('href="'.url('/catalog/pumps').'"', escape: false)
        ->assertSee('<link rel="canonical" href="'.url('/catalog').'">', escape: false);

    expect($this->get('/ua/kataloh')->assertOk()->viewData('records')->pluck('name')->all())->toBe(['Nasosi']);
});

it('lists every dealer at /dealers', function () {
    pageLanguages();
    app(Resources::class)->register(new DealerResource);
    Dealer::create(['name' => 'North', 'slug' => 'north']);
    Dealer::create(['name' => 'South', 'slug' => 'south']);

    $this->get('/dealers')->assertOk()
        ->assertSee('href="'.url('/dealers/north').'"', escape: false)
        ->assertSee('href="'.url('/dealers/south').'"', escape: false);

    $page = $this->get('/dealers/north')->assertOk()->assertSeeText('North');

    expect($page->viewData('children'))->toBeEmpty()
        ->and($page->viewData('records'))->toBeNull()
        ->and($page->viewData('ancestors'))->toBeEmpty();
});

it('renders the theme\'s per-record template chosen by template()', function () {
    app(SiteSettings::class)->put(['theme' => 'full']);
    pageCatalog(pageItems(['template' => fn (Model $record): string => match ($record->getAttribute('slug')) {
        'special' => 'showcase',
        'listed' => 'list',
        default => 'unknown',
    }]));
    $pumps = pageSection('pumps');
    pageItem('special', $pumps);
    pageItem('plain', $pumps);
    pageItem('listed', $pumps);

    $this->get('/catalog/pumps/special')->assertOk()->assertSeeText('THEME full: showcase Special');
    $this->get('/catalog/pumps/plain')->assertOk()->assertSeeText('THEME full: catalog item Plain');
    $this->get('/catalog/pumps/listed')->assertOk()->assertSeeText('THEME full: catalog item Listed');
    // the sections have no view in the theme: Hata's
    $this->get('/catalog/pumps')->assertOk()->assertDontSeeText('THEME full')->assertSee('data-test="resource-records"', escape: false);
});

it('merges publicViewData and refuses a Hata variable name', function () {
    $extra = fn (Model $record): array => ['badge' => 'new '.$record->getAttribute('name')];
    pageCatalog(pageItems(['publicViewData' => function (Model $record) use (&$extra): array {
        return $extra($record);
    }]));
    pageItem('blue-pump', pageSection('pumps'));

    $this->get('/catalog/pumps/blue-pump')->assertOk()->assertViewHas('badge', 'new Blue-pump');

    $extra = fn (): array => ['record' => 'mine'];
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/catalog/pumps/blue-pump'))
        ->toThrow(LogicException::class, "may not replace Hata's variable [record]");
});

it('lets publicMeta change the head', function () {
    pageCatalog(pageItems(['publicMeta' => function (Model $record, PageMeta $meta): void {
        $meta->setTitle('Buy '.$record->getAttribute('name'))->setNoindex();
    }]));
    pageItem('blue-pump', pageSection('pumps'));

    $this->get('/catalog/pumps/blue-pump')->assertOk()
        ->assertSee('<title>Buy Blue-pump</title>', escape: false)
        ->assertSee('name="robots" content="noindex', escape: false);
});

it('fills title, description, image, canonical', function () {
    pageCatalog();
    $photo = Media::factory()->image(800, 600)->create();
    pageItem('blue-pump', pageSection('pumps'), ['summary' => "A sturdy <b>pump</b>\nfor wells. ".str_repeat('Long text. ', 30), 'photo_id' => $photo->id]);

    $response = $this->get('/catalog/pumps/blue-pump')->assertOk()
        ->assertSee('<title>Blue-pump - '.config('app.name').'</title>', escape: false)
        ->assertSee('<meta property="og:title" content="Blue-pump">', escape: false)
        ->assertSee('<link rel="canonical" href="'.url('/catalog/pumps/blue-pump').'">', escape: false)
        ->assertSee('content="'.e($photo->url()), escape: false)
        ->assertSee('src="'.e($photo->url()).'"', escape: false)
        ->assertDontSee('name="robots" content="noindex', escape: false);

    $description = app(PageMeta::class)->description();

    expect($description)->toStartWith('A sturdy pump for wells.')
        ->and(mb_strlen((string) $description))->toBeLessThanOrEqual(160)
        ->and($response->viewData('image')?->is($photo))->toBeTrue();
});

it('hands the page to a getPublicPages controller', function () {
    pageLanguages();
    app(Resources::class)->register(new class extends DealerResource
    {
        public function key(): string
        {
            return 'dealers';
        }

        public function getPublicPages(): array
        {
            return ['show' => PublicPageTestShowController::class];
        }
    });
    Dealer::create(['name' => 'North', 'slug' => 'north']);

    $this->get('/dealers/north')->assertOk()->assertSeeText('custom North en');
    $this->get('/ua/dealers/north')->assertOk()->assertSeeText('custom North uk');
    $this->get('/dealers/missing')->assertNotFound();
});

it('mounts a full-page Livewire component that getPublicPages names', function () {
    pageLanguages();
    app(Resources::class)->register(new class extends DealerResource
    {
        public function key(): string
        {
            return 'dealers';
        }

        public function getPublicPages(): array
        {
            return ['show' => PublicPageTestShowComponent::class];
        }
    });
    Dealer::create(['name' => 'North', 'slug' => 'north']);

    $this->get('/ua/dealers/north')->assertOk()->assertSeeText('live North uk');
});

it('renders a record page in a fixed number of queries, its gallery and drawing in the pictures\' query', function () {
    pageCatalog();
    $photo = Media::factory()->image()->create();
    $images = Media::factory()->image()->count(4)->create();
    $shortSection = pageSectionChain(2, 'short');
    $longSection = pageSectionChain(4, 'long');
    $short = pageItem('short-item', $shortSection, ['photo_id' => $photo->id]);
    $long = pageItem('long-item', $longSection, ['photo_id' => $photo->id, 'drawing_id' => $images[0]->id, 'gallery' => $images->skip(1)->pluck('id')->all()]);
    pageSection('short-child', $shortSection);
    pageSection('long-child', $longSection);

    $count = function (string $url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    expect($count($short->publicUrl()))->toBe($count($long->publicUrl()))
        ->and($count($shortSection->publicUrl()))->toBe($count($longSection->publicUrl()));
});

it('hands the page its public images ready: an image row, a gallery row, the galleries and every picture once', function () {
    pageCatalog();
    $photo = Media::factory()->image()->create();
    $drawing = Media::factory()->image()->create();
    $first = Media::factory()->image()->create();
    $second = Media::factory()->image()->create();
    $document = Media::factory()->document()->create();
    $item = pageItem('blue-pump', pageSection('pumps'), [
        'photo_id' => $photo->id,
        'drawing_id' => $drawing->id,
        'gallery' => [$second->id, $document->id, 999999, $photo->id, $first->id],
    ]);

    $response = $this->get($item->publicUrl())->assertOk()
        ->assertSee('data-test="gallery-gallery"', escape: false)
        ->assertSee($drawing->url(), escape: false);
    $fields = collect($response->viewData('fields'))->keyBy('name');

    expect($fields['drawing_id']['kind'])->toBe('image')
        ->and($fields['drawing_id']['value']->id)->toBe($drawing->id)
        ->and($fields['gallery']['kind'])->toBe('gallery')
        ->and(array_map(fn (Media $image): int => $image->id, $fields['gallery']['value']))->toBe([$second->id, $photo->id, $first->id])
        ->and(array_keys($response->viewData('galleries')))->toBe(['gallery'])
        ->and(array_map(fn (Media $image): int => $image->id, $response->viewData('pictures')))->toBe([$photo->id, $drawing->id, $second->id, $first->id]);

    $bare = pageItem('bare-pump', pageSection('wells'));
    $response = $this->get($bare->publicUrl())->assertOk();

    expect(array_column($response->viewData('fields'), 'name'))->not->toContain('gallery')
        ->and($response->viewData('galleries'))->toBe([])
        ->and($response->viewData('pictures'))->toBe([]);
});

it('presents a relationship select as the related title and a relationship repeater as rows', function () {
    $maker = Maker::query()->forceCreate(['name' => 'Acme']);
    $machine = Machine::query()->forceCreate(['name' => 'Press', 'maker_id' => $maker->id, 'power' => 800, 'featured' => true]);
    $machine->specs()->forceCreate(['name' => 'Weight', 'value' => '20', 'unit' => 'kg', 'position' => 1]);
    $machine->specs()->forceCreate(['name' => 'Power', 'value' => '800', 'position' => 0]);
    $machine = Machine::query()->find($machine->id);

    $fields = app(DisplayFields::class)->forForm(ResourceForm::for(new MachineResource), $machine, ['specs', 'maker_id', 'featured', 'model']);

    expect(array_column($fields, 'name'))->toBe(['specs', 'maker_id', 'featured'])
        ->and($fields[1])->toMatchArray(['kind' => 'text', 'value' => 'Acme'])
        ->and($fields[2])->toMatchArray(['kind' => 'text', 'value' => __('hata::content.public.yes')])
        ->and($fields[0]['kind'])->toBe('rows')
        ->and(array_map(fn (array $row): array => array_column($row, 'value'), $fields[0]['value']))->toBe([['Power', '800'], ['Weight', '20', 'kg']]);
});

it('keeps ancestors of two tables whose ids are the same', function () {
    pageCatalog();
    app(Resources::class)->register(new class extends CatalogPartResource
    {
        public function key(): string
        {
            return 'catalog-parts';
        }

        public function publicAddress(): ?PublicAddress
        {
            return PublicAddress::under(CatalogSectionResource::class, 'section')->nestedIn('parent');
        }
    });
    $pumps = pageSection('pumps');
    // the same id as the section's, on purpose (auto-increments differ per table and database)
    $outer = CatalogPart::query()->forceCreate(['id' => $pumps->id, 'name' => 'Outer', 'slug' => 'outer', 'section_id' => $pumps->id, 'locale' => 'en']);
    $inner = CatalogPart::query()->forceCreate(['id' => $pumps->id + 1000, 'name' => 'Inner', 'slug' => 'inner', 'section_id' => $pumps->id, 'parent_id' => $outer->id, 'locale' => 'en']);

    expect($outer->id)->toBe($pumps->id)
        ->and($inner->path)->toBe('pumps/outer/inner');

    $response = $this->get('/catalog/pumps/outer/inner')->assertOk();

    expect($response->viewData('ancestors')->map(fn (Model $ancestor): string => $ancestor::class.':'.$ancestor->getAttribute('name'))->all())
        ->toBe([CatalogSection::class.':Pumps', CatalogPart::class.':Outer'])
        ->and(array_column($response->viewData('breadcrumbs'), 'label'))->toContain('Pumps', 'Outer', 'Inner');
});

it('leaves out a child without an address', function () {
    pageCatalog();
    $pumps = pageSection('pumps');
    pageSection('wells', $pumps);
    // written past the model, as an import would: no path yet
    DB::table('fixture_catalog_sections')->insert(['name' => 'Imported', 'parent_id' => $pumps->id, 'locale' => 'en', 'translation_group' => (string) Str::ulid(), 'status' => 'published', 'published_at' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now()]);

    $response = $this->get('/catalog/pumps')->assertOk();

    expect($response->viewData('children')->pluck('name')->all())->toBe(['Wells']);
});

it('never prints a script stored in a public rich text field', function () {
    pageCatalog(new class extends CatalogItemResource
    {
        public function key(): string
        {
            return 'catalog-items';
        }

        public function form(): array
        {
            return [...parent::form(), RichEditor::make('notes')->toolbarButtons(['bold'])];
        }

        public function publicAddress(): ?PublicAddress
        {
            return parent::publicAddress()?->fields(['summary', 'notes']);
        }
    });
    $item = pageItem('blue-pump', pageSection('pumps'));
    DB::table('fixture_catalog_items')->where('id', $item->id)->update(['notes' => '<p><strong>Strong</strong> <em>slanted</em></p><script>alert(1)</script><img src="x" onerror="alert(2)">']);

    $this->get('/catalog/pumps/blue-pump')->assertOk()
        ->assertSee('<strong>Strong</strong>', escape: false)
        ->assertDontSee('<script>alert(1)', escape: false)
        ->assertDontSee('onerror', escape: false)
        ->assertDontSee('<em>', escape: false);
});

it('runs the modules\' head hooks on a page getPublicPages replaces', function () {
    pageLanguages();
    Hata::publicMeta()->on('resources.dealers')->add('title', function (PageMeta $meta, array $context): void {
        $meta->setTitle('Dealer '.$context['record']->getAttribute('name').' '.$context['locale']);
    });
    app(Resources::class)->register(new class extends DealerResource
    {
        public function key(): string
        {
            return 'dealers';
        }

        public function getPublicPages(): array
        {
            return ['show' => PublicPageTestShowController::class];
        }
    });
    Dealer::create(['name' => 'North', 'slug' => 'north']);

    $this->get('/dealers/north')->assertOk();

    expect(app(PageMeta::class)->title())->toBe('Dealer North en');
});

it('names a scheduled record in the preview strip of a theme view that includes it bare', function () {
    useThemesFolder(['bare' => "<?php return ['name' => 'Bare'];"]);
    File::put(config('hata.themes.path').'/bare/entry.blade.php', "@include('hata::partials.site.preview-strip')<h1>{{ \$entry->title }}</h1>\n");
    app(SiteSettings::class)->put(['theme' => 'bare']);
    config(['hata.panel.timezone' => 'UTC']);
    $scheduled = Entry::factory()->page()->scheduled()->create(['title' => 'Soon', 'slug' => 'soon', 'path' => 'soon']);
    $this->actingAs(User::factory()->withPermissions(['pages.edit'])->create())->withCookie((string) config('session.cookie'), 'a-session');

    $this->get('/soon')->assertOk()
        ->assertSee('data-test="preview-strip"', escape: false)
        ->assertSeeText(__('hata::content.public.scheduled', ['date' => $scheduled->published_at->tz('UTC')->isoFormat('LLL')]))
        ->assertDontSeeText(__('hata::content.public.draft'));
});

/**
 * The items resource with a public view of its own, as a package brings one.
 */
function pageItemsWithOwnViews(): CatalogItemResource
{
    app('view')->addNamespace('package', dirname(__DIR__, 2).'/fixtures/views/package');

    return new class extends CatalogItemResource
    {
        public function key(): string
        {
            return 'catalog-items';
        }

        public function publicView(Model $record): ?string
        {
            return 'package::item';
        }
    };
}

it('draws a record with the resource\'s own view while the theme has none, and the theme\'s first', function () {
    pageCatalog(pageItemsWithOwnViews());
    $item = pageItem('alpha', pageSection('pumps'));

    $this->get($item->publicUrl())->assertOk()->assertSee('package item: Alpha');

    useThemesFolder(['own' => "<?php return ['name' => 'Own'];"]);
    app(SiteSettings::class)->put(['theme' => 'own']);
    $this->get($item->publicUrl())->assertOk()->assertSee('package item: Alpha');

    File::ensureDirectoryExists(config('hata.themes.path').'/own/resources/catalog-items');
    File::put(config('hata.themes.path').'/own/resources/catalog-items/show.blade.php', "theme item: {{ \$record->name }}\n");
    $this->get($item->publicUrl())->assertOk()->assertSee('theme item: Alpha')->assertDontSee('package item');
});

it('draws the resource\'s own view when the theme\'s fails, without what the failed one pushed', function () {
    pageCatalog(pageItemsWithOwnViews());
    $item = pageItem('alpha', pageSection('pumps'));
    useThemesFolder(['own' => "<?php return ['name' => 'Own'];"]);
    app(SiteSettings::class)->put(['theme' => 'own']);
    File::ensureDirectoryExists(config('hata.themes.path').'/own/resources/catalog-items');
    File::put(config('hata.themes.path').'/own/resources/catalog-items/show.blade.php', "@push('head')<meta name=\"left-behind\">@endpush @php throw new RuntimeException('Broken theme.') @endphp\n");

    $this->get($item->publicUrl())->assertOk()->assertSee('package item: Alpha')->assertDontSee('left-behind', false);
});

it('draws a list with the resource\'s own view', function () {
    app('view')->addNamespace('package', dirname(__DIR__, 2).'/fixtures/views/package');
    pageLanguages();
    app(Resources::class)->register(new class extends CatalogSectionResource
    {
        public function key(): string
        {
            return 'catalog-sections';
        }

        public function publicListView(): ?string
        {
            return 'package::sections';
        }
    });
    $section = pageSection('pumps');

    $this->get(Str::beforeLast((string) $section->publicUrl(), '/'))->assertOk()->assertSee('package sections: Pumps');
});

it('prints what a page\'s view pushes to the head of the built-in layout', function () {
    pageCatalog(pageItemsWithOwnViews());
    $item = pageItem('alpha', pageSection('pumps'));

    $head = Str::before((string) $this->get($item->publicUrl())->assertOk()->getContent(), '</head>');

    expect($head)->toContain('<link rel="stylesheet" href="/vendor/package/package.css">')
        // after Hata's own styles, so a package's rules win
        ->and(strpos($head, 'package.css'))->toBeGreaterThan((int) strrpos($head, 'color-scheme'));
});

it('names the list for visitors apart from the admin', function () {
    pageLanguages();
    app(Resources::class)->register(new class extends CatalogSectionResource
    {
        public function key(): string
        {
            return 'catalog-sections';
        }

        public function publicListLabel(): string
        {
            return 'Our products';
        }
    });
    $section = pageSection('pumps');

    $this->get(Str::beforeLast((string) $section->publicUrl(), '/'))->assertOk()
        ->assertSee('Our products</h1>', escape: false)
        ->assertSee('<title>Our products - ', escape: false);
    expect($this->get($section->publicUrl())->assertOk()->viewData('breadcrumbs')[0]['label'])->toBe('Our products');
});

it('lets a resource complete the trail of a tree its address does not show', function () {
    pageCatalog(new class extends CatalogItemResource
    {
        public function key(): string
        {
            return 'catalog-items';
        }

        public function getPublicAncestors(Model $record, Collection $ancestors): Collection
        {
            return CatalogSection::query()->where('slug', 'machines')->get()->concat($ancestors);
        }
    });
    $machines = pageSection('machines');
    $pumps = pageSection('pumps');
    $item = pageItem('alpha', $pumps);

    $response = $this->get($item->publicUrl())->assertOk();

    expect(array_slice($response->viewData('breadcrumbs'), 1))->toBe([
        ['label' => 'Machines', 'url' => $machines->publicUrl()],
        ['label' => 'Pumps', 'url' => $pumps->publicUrl()],
        ['label' => 'Alpha', 'url' => null],
    ])->and($response->viewData('ancestors')->pluck('name')->all())->toBe(['Machines', 'Pumps'])
        ->and(array_column(app(PageMeta::class)->schemas()['breadcrumbs']['itemListElement'] ?? [], 'name'))->toContain('Machines');
});
