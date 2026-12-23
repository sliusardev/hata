<?php

use App\Models\User;
use Hata\Actions\Settings\SetContentTypeActive;
use Hata\Content\Types\PostsType;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\PublicSite\PublicSource;
use Hata\Support\Seo\Sitemap;
use Hata\Support\Seo\SitemapFile;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;

beforeEach(function () {
    File::deleteDirectory(storage_path(SitemapFile::FOLDER));
    config(['app.url' => url('/')]);
    app(ContentTypes::class)->register(new PostsType);
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    $this->about = keptPage('about');
    $this->travel(5)->minutes();
});

afterEach(fn () => File::deleteDirectory(storage_path(SitemapFile::FOLDER)));

function keptPage(string $slug, array $attributes = [], string $state = 'published'): Entry
{
    return Entry::factory()->{$state}()->create(['type' => 'pages', 'locale' => 'en', 'slug' => $slug, 'path' => $slug, ...$attributes]);
}

/**
 * @return array{string, bool} the sitemap and whether its records were read for it
 */
function keptSitemap(string $address = '/sitemap.xml'): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $xml = test()->get($address)->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8')->streamedContent();
    DB::disableQueryLog();

    return [$xml, array_any(DB::getQueryLog(), fn (array $query): bool => str_contains(str_replace(['"', '`'], '', $query['query']), 'order by entry_group_id'))];
}

/**
 * The first sitemap is built and the second is the kept one, the same.
 */
function keepSitemap(): string
{
    [$first, $built] = keptSitemap();
    [$second, $again] = keptSitemap();

    expect($built)->toBeTrue()->and($again)->toBeFalse()->and($second)->toBe($first)
        ->and($first)->toStartWith('<?xml')->toEndWith("</urlset>\n");

    return $first;
}

it('sends the kept sitemap while nothing changed, and builds it again after an hour', function () {
    expect(keepSitemap())->toContain(url('/about'))
        ->and(File::files(storage_path(SitemapFile::FOLDER)))->toHaveCount(2);

    $this->travel(SitemapFile::LIFETIME)->seconds();

    expect(keptSitemap()[1])->toBeTrue();
});

it('builds it again after a change', function (Closure $change, string $address, bool $listed) {
    keepSitemap();
    $change($this->about);

    [$xml, $built] = keptSitemap();

    expect($built)->toBeTrue()->and(str_contains($xml, '<loc>'.url($address).'</loc>'))->toBe($listed);
})->with([
    'a new record' => [fn () => keptPage('new'), '/new', true],
    'a record in the trash' => [fn (Entry $about) => $about->delete(), '/about', false],
    'a delete that leaves no date' => [fn (Entry $about) => DB::table('entries')->where('id', $about->id)->delete(), '/about', false],
    'a language switched off' => [fn () => app(SiteSettings::class)->put(['content_locales' => [['code' => 'en', 'active' => true]]]), '/about', true],
    'the default language with its prefix' => [fn () => app(SiteSettings::class)->put(['content_prefix_default' => true]), '/en/about', true],
    'a content type switched off' => [fn () => app(SetContentTypeActive::class)->handle(User::factory()->withRole('admin')->create(), 'posts', false), '/about', true],
    'a feature' => [fn () => config(['hata.features' => ['shop' => false]]), '/about', true],
    'a resource' => [function () {
        app(Resources::class)->register(new DealerResource);
        Dealer::query()->create(['name' => 'North', 'slug' => 'north', 'path' => 'north', 'created_at' => now()->subYear(), 'updated_at' => now()->subYear()]);
    }, '/dealers/north', true],
]);

it('lists a scheduled record from its moment on', function () {
    keptPage('soon', ['published_at' => now()->addMinutes(30)], 'scheduled');
    $this->travel(5)->minutes();

    expect(keepSitemap())->not->toContain(url('/soon'));

    $this->travel(26)->minutes();

    expect(keptSitemap()[0])->toContain(url('/soon'));
});

it('does not keep what was built within a minute of the last change', function () {
    keptPage('fresh');

    expect(keptSitemap()[1])->toBeTrue()->and(keptSitemap()[1])->toBeTrue();

    // a save committed only now, dated before a change the sitemap has seen
    DB::table('entries')->where('id', $this->about->id)->update(['path' => 'late', 'updated_at' => now()->subSecond()]);

    expect(keptSitemap()[0])->toContain(url('/late'));
});

it('gives the requests that waited the file built meanwhile, however recent the change', function () {
    keptPage('fresh');
    $modified = app(Sitemap::class)->lastModified();
    $kept = app(SitemapFile::class);
    fclose($kept->open($modified));

    $current = new ReflectionMethod($kept, 'current');
    $arguments = [storage_path(SitemapFile::FOLDER.'/http.xml'), app(Sitemap::class)->version($modified)];

    expect($current->invoke($kept, ...[...$arguments, microtime(true) - 5]))->toBeResource()
        ->and($current->invoke($kept, ...[...$arguments, microtime(true)]))->toBeNull();
});

it('keeps one file per scheme of the site\'s own address, and none for another host', function () {
    keepSitemap();

    [$secure, $built] = keptSitemap('https://localhost/sitemap.xml');

    expect($built)->toBeTrue()->and($secure)->toContain('<loc>https://localhost/about</loc>')
        ->and(keptSitemap('http://elsewhere.test/sitemap.xml')[0])->toContain('<loc>http://elsewhere.test/about</loc>')
        ->and(keptSitemap('http://elsewhere.test/sitemap.xml')[1])->toBeTrue()
        ->and(collect(File::files(storage_path(SitemapFile::FOLDER)))->map->getFilename()->sort()->values()->all())
        ->toBe(['http.xml', 'http.xml.lock', 'https.xml', 'https.xml.lock']);
});

it('leaves the kept file whole when a build fails', function () {
    $xml = keepSitemap();
    keptPage('new');
    $this->travel(5)->minutes();

    $broken = Mockery::mock(app(Sitemap::class))->makePartial();
    $broken->shouldReceive('version')->andReturn('another');
    $broken->shouldReceive('lines')->andReturnUsing(function (): Generator {
        yield 'half';
        throw new RuntimeException('gone');
    });

    expect(fn () => (new SitemapFile($broken))->open(now()->toImmutable()))->toThrow(RuntimeException::class)
        ->and(File::exists(storage_path(SitemapFile::FOLDER.'/http.xml.new')))->toBeFalse()
        ->and(File::get(storage_path(SitemapFile::FOLDER.'/http.xml')))->toEndWith($xml)
        ->and(keptSitemap()[0])->toContain(url('/new'));
});

it('streams the sitemap where nothing can be written', function () {
    File::put(storage_path(SitemapFile::FOLDER), 'a file in the folder\'s place');

    try {
        expect(keptSitemap())->sequence(fn ($xml) => $xml->toContain(url('/about')), fn ($built) => $built->toBeTrue());
    } finally {
        File::delete(storage_path(SitemapFile::FOLDER));
    }
});

it('keeps nothing while a resource\'s own query or a module\'s source may change unseen', function (Closure $register) {
    $register();

    expect(keptSitemap()[1])->toBeTrue()->and(keptSitemap()[1])->toBeTrue();
})->with([
    'a public query of the site\'s own' => [fn () => app(Resources::class)->register(new class extends DealerResource
    {
        public function key(): string
        {
            return 'open-dealers';
        }

        public function publicAddress(): ?PublicAddress
        {
            return PublicAddress::base('open-dealers');
        }

        public function getPublicEloquentQuery(): Builder
        {
            return parent::getPublicEloquentQuery()->where('name', '!=', 'Closed');
        }
    })],
    'a source that does not tell its version' => [fn () => Hata::publicSources()->add(new class('shop') extends PublicSource
    {
        public function bases(string $locale): array
        {
            return ['shop'];
        }

        public function lookup(string $locale, string $base, string $rest): ?PublicLookup
        {
            return null;
        }

        public function resolve(PublicLookup $lookup, string $locale, ?HataUser $viewer): ?PublicMatch
        {
            return null;
        }

        public function respond(PublicMatch $match, Request $request): Response
        {
            return new Response;
        }

        public function sitemap(array $activeLocales): Generator
        {
            yield Sitemap::url(url('shop/new'), null, []);
        }
    })],
]);

it('keeps its folder out of the git repository of the site', function () {
    keptSitemap();

    expect(File::get(storage_path(SitemapFile::FOLDER).'/.gitignore'))->toBe("*\n");
});
