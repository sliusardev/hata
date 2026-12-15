<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryStatus;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Models\ResourceRedirect;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resources;
use Hata\Rules\ResourceSlug;
use Hata\Support\Content\ContentTypes;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\PublicSite\PublicRecord;
use Hata\Support\PublicSite\PublicSource;
use Hata\Support\Resources\ResourcePaths;
use Hata\Support\Resources\ResourceSource;
use Hata\Support\Resources\RootPathLock;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\ProductsType;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\DealerResource;
use Tests\Fixtures\Resources\KindLandingResource;
use Tests\Fixtures\Resources\Landing;
use Tests\Fixtures\Resources\LandingResource;
use Tests\Fixtures\Resources\Notice;
use Tests\Fixtures\Resources\NoticeResource;

/**
 * Resources at the site's root beside content's pages (release 6b, root owners): English (the default, unprefixed)
 * and Ukrainian at `/ua`, both on.
 */
beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true, 'prefix' => 'ua']],
        'content_default_locale' => 'en',
    ]);
});

/**
 * A published landing at `$slug` in `$locale`, under `$parent` when given.
 *
 * @param  array<string, mixed>  $more
 */
function rootLanding(string $slug, string $locale = 'en', ?Landing $parent = null, array $more = []): Landing
{
    return Landing::create([
        'name' => ucfirst($slug),
        'slug' => $slug,
        'parent_id' => $parent?->id,
        'locale' => $locale,
        'status' => EntryStatus::Published,
        'published_at' => now()->subMinute(),
        ...$more,
    ]);
}

function rootPage(string $slug, string $locale = 'en'): Entry
{
    return Entry::factory()->page()->published()->inLocale($locale)->create(['title' => ucfirst($slug).' page', 'slug' => $slug, 'path' => $slug]);
}

/**
 * The queries a request runs whose bindings hold `$binding` (the lookups of one path).
 */
function rootLookupQueries(Closure $request, string $binding): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    $log = DB::getQueryLog();
    DB::disableQueryLog();

    return count(array_filter($log, fn (array $query): bool => in_array($binding, $query['bindings'], true)));
}

/**
 * A module's source at the root holding one public record at `/shop-item`.
 */
function rootModuleSource(): PublicSource
{
    return new class('shop', order: 20) extends PublicSource
    {
        public function bases(string $locale): array
        {
            return [''];
        }

        public function lookup(string $locale, string $base, string $rest): ?PublicLookup
        {
            if ($rest !== 'shop-item') {
                return null;
            }

            return new PublicLookup($this, new class implements PublicRecord
            {
                public function isPublic(): bool
                {
                    return true;
                }

                public function publicUrl(?string $locale = null): string
                {
                    return url('shop-item');
                }

                public function publicLocale(): ?string
                {
                    return null;
                }
            }, redirect: false);
        }

        public function resolve(PublicLookup $lookup, string $locale, ?HataUser $viewer): ?PublicMatch
        {
            return $lookup->record === null ? null : PublicMatch::record($this, $lookup->record);
        }

        public function respond(PublicMatch $match, Request $request): Response
        {
            return response('The shop item');
        }

        public function sitemap(array $activeLocales): Generator
        {
            yield from [];
        }

        public function lastModified(): ?CarbonImmutable
        {
            return null;
        }
    };
}

describe('registration', function () {
    it('registers a resource at the root, a tree with nestedIn(), and lists the root owners per language', function () {
        $resources = app(Resources::class);
        $resources->register($landings = new LandingResource);
        $resources->register($notices = new NoticeResource);
        $resources->register($catalog = new CatalogSectionResource);
        // content's pages are a root owner too, registered first
        $pages = $resources->get('pages');

        expect($resources->atRoot('en'))->toBe([$pages, $landings, $notices])
            ->and($resources->atRoot('uk'))->toBe([$pages, $landings])
            ->and($resources->publicBases('en'))->toBe(['catalog'])
            ->and($resources->publicBases('uk'))->toBe(['oholoshennia', 'kataloh'])
            ->and($resources->sharingBase($notices, 'en'))->toBe([$pages, $landings, $notices])
            ->and($resources->sharingBase($notices, 'uk'))->toBe([$notices])
            ->and($resources->sharingBase($catalog, 'en'))->toBe([$catalog])
            ->and(app(ResourceSource::class)->bases('en'))->toBe(['catalog', ''])
            ->and(app(ResourceSource::class)->bases('uk'))->toBe(['oholoshennia', 'kataloh', ''])
            ->and($resources->isAtRoot($landings, 'uk'))->toBeTrue()
            ->and($resources->isAtRoot($notices, 'uk'))->toBeFalse();
    });

    it('refuses a resource at the root without translations', function () {
        expect(fn () => app(Resources::class)->register(new class extends DealerResource
        {
            public function key(): string
            {
                return 'dealers';
            }

            public function publicAddress(): ?PublicAddress
            {
                return PublicAddress::root();
            }
        }))->toThrow(ResourceRegistrationException::class, 'not translatable');
    });

    it('refuses a second public resource of a model unless both tell their records apart', function () {
        $resources = app(Resources::class);
        $resources->register(new KindLandingResource('landing'));
        $resources->register(new KindLandingResource('offer'));

        expect(fn () => $resources->register(new LandingResource))->toThrow(ResourceRegistrationException::class);
    });

    it('finds the resource of a record of a shared model in memory', function () {
        $resources = app(Resources::class);
        $resources->register($landing = new KindLandingResource('landing'));
        $resources->register($offer = new KindLandingResource('offer'));

        $records = array_map(fn (string $kind): Landing => (new Landing)->forceFill(['kind' => $kind]), ['offer', 'landing', 'other']);

        DB::enableQueryLog();
        DB::flushQueryLog();

        expect($resources->publicResourceOf($records[0]))->toBe($offer)
            ->and($resources->publicResourceOf($records[1]))->toBe($landing)
            ->and($resources->publicResourceOf($records[2]))->toBeNull()
            ->and(DB::getQueryLog())->toBe([]);
    });
});

describe('lookup', function () {
    beforeEach(function () {
        app(Resources::class)->register(new LandingResource);
    });

    it('finds a root record, a child and a translation at their addresses', function () {
        $promo = rootLanding('promo');
        rootLanding('winter', parent: $promo);
        rootLanding('aktsiia', 'uk', more: ['translation_group' => $promo->translation_group]);

        expect($promo->publicUrl())->toBe(url('promo'));

        $this->get('/promo')->assertOk()->assertSeeText('Promo');
        $this->get('/promo/winter')->assertOk()->assertSeeText('Winter');
        $this->get('/ua/aktsiia')->assertOk()->assertSeeText('Aktsiia');
        $this->get('/aktsiia')->assertNotFound();
        $this->get('/missing')->assertNotFound();
    });

    it('hides a draft from a guest', function () {
        rootLanding('draft', more: ['status' => EntryStatus::Draft]);

        $this->get('/draft')->assertNotFound();
    });

    it('lists the root records in the sitemap, with no list at the root', function () {
        rootLanding('promo');

        expect($this->get('/sitemap.xml')->assertOk()->streamedContent())
            ->toContain('<loc>'.url('promo').'</loc>')
            ->not->toContain('<loc>'.url('/').'/</loc>')
            ->not->toContain('<loc>'.url('/').'</loc><lastmod');
    });

    it('answers a page before a root record at the same path written around Hata', function () {
        rootPage('about');
        Landing::query()->insert(['name' => 'Raw', 'kind' => 'landing', 'locale' => 'en', 'translation_group' => (string) str()->ulid(), 'status' => 'published', 'published_at' => now()->subMinute(), 'slug' => 'about', 'path' => 'about']);

        $this->get('/about')->assertOk()->assertSeeText('About page');
    });

    it('answers the earliest registered root content type when two hold one path written around Hata, in one query', function () {
        app(ContentTypes::class)->register(new class extends ProductsType
        {
            public function key(): string
            {
                return 'adverts';
            }

            public function base(string $locale): ?string
            {
                return null;
            }
        });
        // the later type's row first and its key first in the index, so an unordered read would meet it first; its path is written around Hata
        $special = Entry::factory()->published()->create(['type' => 'adverts', 'locale' => 'en', 'title' => 'Special', 'slug' => 'special', 'path' => 'special']);
        rootPage('about');
        Entry::query()->whereKey($special->id)->update(['path' => 'about']);
        $this->get('/about');

        expect(rootLookupQueries(fn () => $this->get('/about')->assertOk()->assertSeeText('About page')->assertDontSeeText('Special'), 'about'))->toBe(1);
    });

    it('redirects an old path after a rename', function () {
        $promo = rootLanding('promo');
        rootLanding('winter', parent: $promo);
        $promo->update(['slug' => 'sale']);

        $this->get('/promo')->assertRedirect(url('sale'))->assertStatus(301);
        $this->get('/promo/winter')->assertRedirect(url('sale/winter'));
    });

    it('keeps the old address as a 301 when a record moves to another language', function () {
        $promo = rootLanding('promo');
        $promo->update(['locale' => 'uk']);

        expect($promo->fresh()->path)->toBe('promo')
            ->and(ResourceRedirect::query()->where('resource', 'landings')->get(['locale', 'path', 'record_key'])->toArray())
            ->toBe([['locale' => 'en', 'path' => 'promo', 'record_key' => $promo->id]]);

        $this->get('/promo')->assertStatus(301)->assertRedirect(url('ua/promo'));
        $this->get('/ua/promo')->assertOk();
    });

    it('keeps the old address of a record that moves language and path', function () {
        $promo = rootLanding('promo');
        $promo->update(['locale' => 'uk', 'slug' => 'aktsiia']);

        $this->get('/promo')->assertStatus(301)->assertRedirect(url('ua/aktsiia'));
    });

    it('answers a bare base only for a resource with a list', function () {
        app(Resources::class)->register(new NoticeResource);
        Notice::create(['name' => 'Closed', 'slug' => 'zachyneno', 'locale' => 'uk']);
        Notice::create(['name' => 'Open', 'slug' => 'open', 'locale' => 'en']);

        $this->get('/ua/oholoshennia')->assertOk();
        $this->get('/ua/oholoshennia/zachyneno')->assertOk()->assertSeeText('Closed');
        $this->get('/open')->assertOk()->assertSeeText('Open');
    });

    it('answers 404 at the bare base of a resource without a list', function () {
        app(Resources::class)->register(new class extends NoticeResource
        {
            public function key(): string
            {
                return 'notices';
            }

            public function hasPublicList(): bool
            {
                return false;
            }
        });
        Notice::create(['name' => 'Closed', 'slug' => 'zachyneno', 'locale' => 'uk']);

        $this->get('/ua/oholoshennia')->assertNotFound();
        $this->get('/ua/oholoshennia/zachyneno')->assertOk();
    });
});

describe('one address space', function () {
    beforeEach(function () {
        app(Resources::class)->register(new LandingResource);
    });

    it('suffixes and refuses a root record\'s slug a page holds, trashed or not, and takes over a page\'s old path', function () {
        rootPage('about');
        rootPage('gone')->delete();
        rootPage('old')->update(['slug' => 'new']);

        expect(rootLanding('about')->path)->toBe('about-2')
            ->and(rootLanding('gone')->path)->toBe('gone-2')
            // one address space: a record takes an old path, whose redirect goes, as below a base
            ->and(rootLanding('old')->path)->toBe('old')
            ->and(ResourceRedirect::query()->where('path', 'old')->exists())->toBeFalse()
            // a page of another language does not count
            ->and(rootLanding('about', 'uk')->path)->toBe('about');

        $landing = new Landing(['locale' => 'en']);
        $validator = Validator::make(['slug' => 'about'], ['slug' => [new ResourceSlug(app(Resources::class)->get('landings'), $landing)]]);

        // a page is a record of the same address space: the path is taken, not reserved
        expect($validator->errors()->first('slug'))->toBe(__('hata::resources.form.slug.taken'));
    });

    it('refuses and suffixes a page slug a root record holds', function () {
        rootLanding('promo');
        rootLanding('hidden')->delete();
        $pages = app(ContentTypes::class)->get('pages');

        expect(rootPage('promo')->path)->toBe('promo-2')
            ->and(rootPage('hidden')->path)->toBe('hidden-2')
            ->and(rootPage('promo', 'uk')->path)->toBe('promo')
            ->and(Validator::make(['slug' => 'promo'], ['slug' => [new ResourceSlug($pages, new Entry(['type' => 'pages', 'locale' => 'en']))]])->errors()->first('slug'))
            ->toBe(__('hata::resources.form.slug.taken'));
    });

    it('lets a page take a root record\'s old path, which a module source at the root may not', function () {
        $offer = rootLanding('offer');
        $offer->update(['slug' => 'deal']);
        $pages = app(ContentTypes::class)->get('pages');

        $this->get('/offer')->assertStatus(301)->assertRedirect(url('deal'));

        expect(app(ResourcePaths::class)->holdsAtRoot('en', 'offer'))->toBeTrue()
            ->and(Validator::make(['slug' => 'offer'], ['slug' => [new ResourceSlug($pages, new Entry(['type' => 'pages', 'locale' => 'en']))]])->passes())->toBeTrue()
            ->and(rootPage('offer')->path)->toBe('offer')
            ->and(ResourceRedirect::query()->where('path', 'offer')->exists())->toBeFalse();

        $this->get('/offer')->assertOk()->assertSee('Offer page');
    });

    it('holds a path once across root tables', function () {
        app(Resources::class)->register(new NoticeResource);
        Notice::create(['name' => 'Hours', 'slug' => 'hours', 'locale' => 'en']);
        rootLanding('promo');

        expect(rootLanding('hours')->path)->toBe('hours-2')
            ->and(Notice::create(['name' => 'Promo', 'slug' => 'promo', 'locale' => 'en'])->path)->toBe('promo-2')
            // in Ukrainian the notices sit at a base of their own
            ->and(Notice::create(['name' => 'Promo', 'slug' => 'promo', 'locale' => 'uk'])->path)->toBe('promo');
    });

    it('reserves the reserved names and every public base for a root record, not below a parent', function () {
        app(Resources::class)->register(new CatalogSectionResource);
        app(Resources::class)->register(new NoticeResource);
        app(ContentTypes::class)->register(new ProductsType);
        $parent = rootLanding('parent');

        expect(rootLanding('admin')->path)->toBe('admin-2')
            ->and(rootLanding('catalog')->path)->toBe('catalog-2')
            ->and(rootLanding('kataloh', 'uk')->path)->toBe('kataloh-2')
            ->and(rootLanding('oholoshennia', 'uk')->path)->toBe('oholoshennia-2')
            ->and(rootLanding('oholoshennia')->path)->toBe('oholoshennia')
            ->and(rootLanding('products')->path)->toBe('products-2')
            ->and(rootLanding('admin', parent: $parent)->path)->toBe('parent/admin');
    });

    it('keeps out of a module source\'s paths at the root, which answers them', function () {
        Hata::publicSources()->add(rootModuleSource());
        $sources = Hata::publicSources();

        $this->get('/shop-item')->assertOk()->assertSeeText('The shop item');

        rootLanding('promo');
        rootPage('about');

        expect($sources->rootHolder('en', 'shop-item')?->key)->toBe('shop')
            ->and($sources->rootHolder('en', 'promo')?->key)->toBe(ResourceSource::KEY)
            // content's pages are root owners of the resources' engine: its `holds()` answers for them
            ->and($sources->rootHolder('en', 'about')?->key)->toBe(ResourceSource::KEY)
            ->and($sources->rootHolder('en', 'about', except: ResourceSource::KEY))->toBeNull()
            ->and($sources->rootHolder('en', 'nothing'))->toBeNull()
            ->and(array_map(fn (PublicSource $source): string => $source->key, $sources->atRoot('en')))->toBe([ResourceSource::KEY, 'shop'])
            ->and(rootLanding('shop-item')->path)->toBe('shop-item-2')
            ->and(rootPage('shop-item')->path)->toBe('shop-item-3');
    });
});

describe('concurrent saves at a shared root', function () {
    beforeEach(function () {
        seedRolesAndPermissions();
        $this->admin = User::factory()->withRole('admin')->create();
        // a save waits for no one in a test: a held lock refuses at once
        app(RootPathLock::class)->waitSeconds = 0;
    });

    /**
     * Holds the root's lock of the path in English as another save would (another owner).
     */
    function holdRootElsewhere(string $path): Lock
    {
        $lock = Cache::lock(RootPathLock::name('en', $path), RootPathLock::SECONDS);

        expect($lock->get())->toBeTrue();

        return $lock;
    }

    it('takes no lock when only the pages are at the root', function () {
        holdRootElsewhere('about');

        expect(app(RootPathLock::class)->isShared('en'))->toBeFalse()
            ->and(saveEntry($this->admin, 'pages', 'en', ['title' => 'About', 'slug' => 'about'])->path)->toBe('about');
    });

    it('refuses a page, a root record and a child below a root record while another save holds the address', function () {
        app(Resources::class)->register(new LandingResource);
        $promo = rootLanding('promo');
        holdRootElsewhere('about');
        holdRootElsewhere('promo');

        expect(app(RootPathLock::class)->isShared('en'))->toBeTrue()
            ->and(fn () => saveEntry($this->admin, 'pages', 'en', ['title' => 'About', 'slug' => 'about']))
            ->toThrow(ValidationException::class, __('hata::resources.form.address.busy'))
            // a title made into the slug, a save around the admin, and a record below the held first segment
            ->and(fn () => saveEntry($this->admin, 'pages', 'en', ['title' => 'About']))->toThrow(ValidationException::class)
            ->and(fn () => rootLanding('about'))->toThrow(ValidationException::class)
            ->and(fn () => rootLanding('winter', parent: $promo))->toThrow(ValidationException::class)
            ->and(Entry::query()->where('path', 'about')->exists())->toBeFalse()
            // another first segment, or another language, is not held
            ->and(saveEntry($this->admin, 'pages', 'en', ['title' => 'Contacts', 'slug' => 'contacts'])->path)->toBe('contacts')
            ->and(saveEntry($this->admin, 'pages', 'uk', ['title' => 'Про нас', 'slug' => 'about'])->path)->toBe('about');
    });

    it('takes the lock of a suffixed slug\'s own first segment too', function () {
        app(Resources::class)->register(new LandingResource);
        rootLanding('about');
        holdRootElsewhere('about-2');

        expect(fn () => saveEntry($this->admin, 'pages', 'en', ['title' => 'About']))->toThrow(ValidationException::class);
    });

    it('lets the lock go after the save commits, and after a save that fails', function () {
        app(Resources::class)->register(new LandingResource);
        $locks = app(RootPathLock::class);

        saveEntry($this->admin, 'pages', 'en', ['title' => 'About', 'slug' => 'about']);

        $free = Cache::lock(RootPathLock::name('en', 'about'), 1);

        expect($locks->holds('en', 'about'))->toBeFalse()
            ->and($free->get())->toBeTrue();

        $free->release();

        // the slug is taken: refused after the lock was taken, inside the save's transaction
        expect(fn () => saveEntry($this->admin, 'pages', 'en', ['title' => 'Again', 'slug' => 'about']))
            ->toThrow(ValidationException::class, __('hata::resources.form.slug.taken'));

        expect($locks->holds('en', 'about'))->toBeFalse()
            ->and(Cache::lock(RootPathLock::name('en', 'about'), 1)->get())->toBeTrue();
    });
});

describe('cost', function () {
    it('asks no resource table for a root miss when no resource is at the root', function () {
        app(Resources::class)->register(new CatalogSectionResource);
        $this->get('/missing');

        // the page and its redirect: what a pages-only site paid before
        expect(rootLookupQueries(fn () => $this->get('/missing')->assertNotFound(), 'missing'))->toBe(2);
    });

    it('adds one query per root table and one shared redirect query to a root miss', function () {
        app(Resources::class)->register(new LandingResource);
        $this->get('/missing');

        // the pages' record, the landings' record, then one redirect query across both tables
        expect(rootLookupQueries(fn () => $this->get('/missing')->assertNotFound(), 'missing'))->toBe(3);

        app(Resources::class)->register(new NoticeResource);

        expect(rootLookupQueries(fn () => $this->get('/missing')->assertNotFound(), 'missing'))->toBe(4);
    });

    it('asks the resources of one table in one query', function () {
        app(Resources::class)->register(new KindLandingResource('landing'));
        app(Resources::class)->register(new KindLandingResource('offer'));
        rootLanding('sale', more: ['kind' => 'offer']);
        $this->get('/missing');

        expect(rootLookupQueries(fn () => $this->get('/missing')->assertNotFound(), 'missing'))->toBe(3)
            // the pages' record, then the one landings query
            ->and(rootLookupQueries(fn () => $this->get('/sale')->assertOk(), 'sale'))->toBe(2)
            ->and(app(ResourcePaths::class)->holdsAtRoot('en', 'sale'))->toBeTrue();

        // one space across the kinds; a row of a kind no resource owns is no one's
        Landing::query()->insert(['name' => 'Raw', 'kind' => 'other', 'locale' => 'en', 'translation_group' => (string) str()->ulid(), 'status' => 'published', 'published_at' => now()->subMinute(), 'slug' => 'raw', 'path' => 'raw']);

        expect(rootLanding('sale', more: ['kind' => 'landing'])->path)->toBe('sale-2');
        $this->get('/raw')->assertNotFound();
    });

    it('runs no resource query for a page at the root', function () {
        app(Resources::class)->register(new LandingResource);
        rootPage('about');
        $this->get('/about');

        expect(rootLookupQueries(fn () => $this->get('/about')->assertOk(), 'about'))->toBe(1);
    });
});
