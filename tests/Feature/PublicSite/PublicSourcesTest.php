<?php

use Carbon\CarbonImmutable;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\PublicSite\PublicRecord;
use Hata\Support\PublicSite\PublicSource;
use Hata\Support\PublicSite\PublicSources;
use Hata\Support\Resources\ResourceSource;
use Hata\Support\Seo\Sitemap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\ProductsType;
use Tests\Fixtures\Resources\DealerResource;

/**
 * A module's source: claims `$base` in every language and holds one public record, `blue`.
 */
function widgetSource(string $base = 'widgets', ?CarbonImmutable $modified = null): PublicSource
{
    return new class('widgets', $base, $modified) extends PublicSource
    {
        public function __construct(string $key, private readonly string $base, private readonly ?CarbonImmutable $modified)
        {
            parent::__construct($key);
        }

        public function bases(string $locale): array
        {
            return [$this->base];
        }

        public function lookup(string $locale, string $base, string $rest): ?PublicLookup
        {
            if ($rest !== 'blue') {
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
                    return url('widgets/blue');
                }

                public function publicLocale(): ?string
                {
                    return null;
                }
            }, redirect: false);
        }

        public function resolve(PublicLookup $lookup, string $locale, ?HataUser $viewer): ?PublicMatch
        {
            return $lookup->record === null ? null : PublicMatch::record($this, $lookup->record, preview: false);
        }

        public function respond(PublicMatch $match, Request $request): Response|RedirectResponse
        {
            return response('The blue widget');
        }

        public function sitemap(array $activeLocales): Generator
        {
            yield Sitemap::url(url('widgets/blue'), $this->modified, []);
        }

        public function lastModified(): ?CarbonImmutable
        {
            return $this->modified;
        }
    };
}

it('registers the resources source, content\'s types among its resources, as the only one', function () {
    expect(Hata::publicSources()->has('content'))->toBeFalse()
        ->and(Hata::publicSources()->find('resources'))->toBeInstanceOf(ResourceSource::class);
});

it('lets a module source claim a base and answer its address', function () {
    Hata::publicSources()->add(widgetSource());

    $this->get('/widgets/blue')->assertOk()->assertSeeText('The blue widget');
    $this->get('/widgets/missing')->assertNotFound();
});

it('refuses a source base equal to a content type base', function () {
    app(ContentTypes::class)->register(new ProductsType);

    expect(fn () => Hata::publicSources()->add(widgetSource('products')))
        ->toThrow(fn (LogicException $exception) => expect($exception->getMessage())->toContain('[widgets]')->toContain('[products]'));
});

it('lets a source share the root with content\'s pages, asked after them', function () {
    Hata::publicSources()->add(widgetSource(''));

    $this->get('/blue')->assertOk()->assertSeeText('The blue widget');
    $this->get('/missing')->assertNotFound();

    // a page's save keeps out of a path the source holds (`holds()`)
    expect(Entry::factory()->page()->published()->inLocale('en')->create(['title' => 'Blue page', 'slug' => 'blue'])->path)->toBe('blue-2');

    // one written around the engine at the source's path answers first
    Entry::factory()->page()->published()->inLocale('en')->createQuietly(['title' => 'Blue page', 'slug' => 'blue', 'path' => 'blue']);

    $this->get('/blue')->assertOk()->assertSeeText('Blue page')->assertDontSeeText('The blue widget');
});

it('refuses a content type whose base a source already claims', function () {
    Hata::publicSources()->add(widgetSource('products'));

    expect(fn () => app(ContentTypes::class)->register(new ProductsType))
        ->toThrow(fn (LogicException $exception) => expect($exception->getMessage())->toContain('[widgets]')->toContain('[products]'));
});

it('refuses a source base that is reserved', function () {
    expect(fn () => Hata::publicSources()->add(widgetSource('sitemap.xml')))->toThrow(LogicException::class);
    expect(fn () => Hata::publicSources()->add(widgetSource('en')))->toThrow(LogicException::class, '[en]');
});

it('runs no query for an address the module source does not claim', function () {
    $selects = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/no-such-page')->assertNotFound();
        $count = count(array_filter(DB::getQueryLog(), fn (array $query): bool => str_starts_with(strtolower($query['query']), 'select')));
        DB::disableQueryLog();

        return $count;
    };

    // warm up, so settings read once per process do not count
    $this->get('/no-such-page');
    $before = $selects();

    Hata::publicSources()->add(widgetSource());

    expect($before)->toBeGreaterThan(0)
        ->and($selects())->toBe($before);
});

it('lists the addresses of a module source in the sitemap and moves Last-Modified with it', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC'));
    Entry::factory()->create(['path' => 'about']);
    $this->travelBack();

    $contentOnly = $this->get('/sitemap.xml')->headers->get('Last-Modified');
    $later = CarbonImmutable::parse('2026-12-05 08:00:00', 'UTC');

    Hata::publicSources()->add(widgetSource(modified: $later));

    $response = $this->get('/sitemap.xml')->assertOk();

    expect($response->streamedContent())->toContain('<loc>'.url('widgets/blue').'</loc>')
        ->and($response->headers->get('Last-Modified'))->toBe($later->toRfc7231String())
        ->and($contentOnly)->not->toBe($later->toRfc7231String());
});

it('keeps the Last-Modified of content when a module source changed earlier', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00:00', 'UTC'));
    Entry::factory()->create(['path' => 'about']);
    $this->travelBack();

    $contentOnly = $this->get('/sitemap.xml')->headers->get('Last-Modified');

    Hata::publicSources()->add(widgetSource(modified: CarbonImmutable::parse('2026-01-01', 'UTC')));

    expect($this->get('/sitemap.xml')->headers->get('Last-Modified'))->toBe($contentOnly);
});

it('registers the resources source alone', function () {
    expect(array_map(fn (PublicSource $source): string => $source->key, array_values(Hata::publicSources()->all())))->toBe(['resources']);
});

it('refuses a module source whose base a public resource holds', function () {
    app(Resources::class)->register(new DealerResource);

    expect(fn () => Hata::publicSources()->add(widgetSource('dealers')))
        ->toThrow(fn (LogicException $exception) => expect($exception->getMessage())->toContain('[widgets]')->toContain('[resources.dealers]'));
});

it('refuses a content type whose base a public resource holds', function () {
    app(Resources::class)->register(new class extends DealerResource
    {
        public function key(): string
        {
            return 'dealers';
        }

        public function publicAddress(): ?PublicAddress
        {
            return PublicAddress::base('products');
        }
    });

    expect(fn () => app(ContentTypes::class)->register(new ProductsType))
        ->toThrow(fn (LogicException $exception) => expect($exception->getMessage())->toContain('[products]')->toContain('[resources.dealers]'));
});

it('checks no base on a web request of a production site', function () {
    $console = new ReflectionProperty(app(), 'isRunningInConsole');
    $was = $console->getValue(app());
    $environment = app()->environment();

    try {
        $console->setValue(app(), false);
        app()->detectEnvironment(fn (): string => 'production');

        expect(PublicSources::checksBases())->toBeFalse();
        Hata::publicSources()->add(widgetSource('sitemap.xml'));
    } finally {
        $console->setValue(app(), $was);
        app()->detectEnvironment(fn (): string => $environment);
    }

    expect(PublicSources::checksBases())->toBeTrue()
        ->and(fn () => Hata::publicSources()->add(widgetSource('en')))->toThrow(LogicException::class);
});
