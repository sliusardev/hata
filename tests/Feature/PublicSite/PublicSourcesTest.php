<?php

use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Support\Content\ContentSource;
use Hata\Support\Content\ContentTypes;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\PublicSite\PublicRecord;
use Hata\Support\PublicSite\PublicSource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\ProductsType;

/**
 * A module's source: claims `$base` in every language and holds one public record, `blue`.
 */
function widgetSource(string $base = 'widgets'): PublicSource
{
    return new class('widgets', $base) extends PublicSource
    {
        public function __construct(string $key, private readonly string $base)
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
            yield from [];
        }
    };
}

it('registers content as the first public source', function () {
    expect(Hata::publicSources()->has('content'))->toBeTrue()
        ->and(Hata::publicSources()->find('content'))->toBeInstanceOf(ContentSource::class);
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

it('refuses a source at the root, which content holds', function () {
    expect(fn () => Hata::publicSources()->add(widgetSource('')))
        ->toThrow(fn (LogicException $exception) => expect($exception->getMessage())->toContain('[widgets]')->toContain('[pages]'));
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
