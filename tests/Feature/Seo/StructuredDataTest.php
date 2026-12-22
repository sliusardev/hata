<?php

use App\Models\User;
use Hata\Content\Types\PostsType;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Seo\PageMeta;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;

beforeEach(function () {
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'site_name' => 'Hata',
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]],
        'content_default_locale' => 'uk',
        'timezone' => 'Europe/Kyiv',
    ]);
});

/**
 * The page's blocks by their type; empty without the element.
 *
 * @return array<string, array<string, mixed>>
 */
function schemaOf(TestResponse $response): array
{
    $count = preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $response->assertOk()->getContent(), $found);

    if ($count === 0) {
        return [];
    }

    expect($count)->toBe(1);
    $data = json_decode($found[1][0], true, flags: JSON_THROW_ON_ERROR);
    expect($data['@context'])->toBe('https://schema.org');

    return collect($data['@graph'])->keyBy('@type')->all();
}

function schemaPost(array $attributes = []): Entry
{
    if (! app(ContentTypes::class)->isActive('posts')) {
        app(ContentTypes::class)->register(new PostsType);
    }

    return Entry::factory()->published()->inLocale('uk')->create(['type' => 'posts', 'title' => 'Стілець', 'slug' => 'chair', 'path' => 'chair', ...$attributes]);
}

it('describes the company and the site on the home page', function () {
    $this->useHomeType();
    homeRecord('uk');
    app(SiteSettings::class)->put([
        'company_type' => 'LocalBusiness',
        'company_legal_name' => 'ТОВ «Хата»',
        'company_phones' => ['+380 44 123 45 67', '+380 50 000 00 00'],
        'company_email' => 'hello@example.com',
        'company_street' => ['uk' => 'вул. Садова, 1'],
        'company_city' => ['uk' => 'Київ'],
        'company_postal_code' => '01001',
        'company_country' => 'UA',
        'company_links' => ['https://www.instagram.com/hata'],
    ]);

    $schema = schemaOf($this->get('/'));

    expect($schema['LocalBusiness'])->toMatchArray([
        'name' => 'Hata',
        'legalName' => 'ТОВ «Хата»',
        'url' => route('home'),
        'telephone' => ['+380 44 123 45 67', '+380 50 000 00 00'],
        'email' => 'hello@example.com',
        'address' => ['@type' => 'PostalAddress', 'streetAddress' => 'вул. Садова, 1', 'addressLocality' => 'Київ', 'postalCode' => '01001', 'addressCountry' => 'UA'],
        'sameAs' => ['https://www.instagram.com/hata'],
    ])->and($schema['WebSite'])->toMatchArray([
        'name' => 'Hata',
        'url' => route('home'),
        'inLanguage' => 'uk',
        'publisher' => ['@id' => $schema['LocalBusiness']['@id']],
    ]);
});

it('says only the name and the address of a site without company data', function () {
    $this->useHomeType();
    homeRecord('uk');

    expect(array_keys(schemaOf($this->get('/'))['Organization']))->toBe(['@type', '@id', 'name', 'url']);
});

it('calls a place without an address an organization', function () {
    $this->useHomeType();
    homeRecord('uk');
    app(SiteSettings::class)->put(['company_type' => 'LocalBusiness', 'company_country' => 'UA']);

    expect(schemaOf($this->get('/')))->toHaveKey('Organization')->not->toHaveKey('LocalBusiness');
});

it('describes the site itself on the default language\'s home only', function () {
    $this->useHomeType();
    homeRecord('uk');
    homeRecord('en');

    expect(array_keys(schemaOf($this->get('/en'))))->toBe(['Organization']);
});

it('says nothing on Hata\'s introduction', function () {
    expect(schemaOf($this->get('/')))->toBe([]);
});

it('describes a post and the way to it', function () {
    $image = Media::factory()->image(1200, 630)->create();
    $post = schemaPost(['excerpt' => 'Про стілець', 'image_id' => $image->id, 'published_at' => '2026-01-10 10:00:00', 'updated_at' => '2026-02-01 10:00:00']);

    $schema = schemaOf($this->get($post->url(false)));

    expect($schema['BlogPosting'])->toMatchArray([
        'headline' => 'Стілець',
        'description' => 'Про стілець',
        'image' => url($image->url()),
        'datePublished' => '2026-01-10T12:00:00+02:00',
        'dateModified' => '2026-02-01T12:00:00+02:00',
        'mainEntityOfPage' => $post->url(),
        'publisher' => ['@type' => 'Organization', 'name' => 'Hata', 'url' => route('home')],
    ])->not->toHaveKey('author')
        ->and($schema['BreadcrumbList']['itemListElement'])->toBe([
            ['@type' => 'ListItem', 'position' => 1, 'name' => __('hata::content.types.posts.plural', [], 'uk'), 'item' => $post->type()->listUrl('uk')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Стілець'],
        ]);
});

it('does not pass the site\'s image for the post\'s, nor an edit before the date for a change', function () {
    config(['hata.seo.image' => Media::factory()->image()->create()->id]);
    $post = schemaPost(['published_at' => '2026-01-10 10:00:00', 'updated_at' => '2026-01-01 10:00:00']);

    $article = schemaOf($this->get($post->url(false)))['BlogPosting'];

    expect($article)->not->toHaveKey('image')->and($article['dateModified'])->toBe($article['datePublished']);
});

it('says nothing on a page at the top, on a list and on a preview', function () {
    Entry::factory()->page()->published()->inLocale('uk')->create(['title' => 'Про нас', 'slug' => 'about', 'path' => 'about']);
    Entry::factory()->page()->draft()->inLocale('uk')->create(['title' => 'Чернетка', 'slug' => 'draft', 'path' => 'draft']);

    expect(schemaOf($this->get('/about')))->toBe([])
        ->and(schemaOf($this->get(schemaPost()->type()->listUrl('uk'))))->toBe([]);

    $this->actingAs(User::factory()->withRole('editor')->create())->withCookie((string) config('session.cookie'), 'a-session');
    Hata::publicMeta()->on('content.pages')->add('mine', fn (PageMeta $meta) => $meta->schema('mine', ['@type' => 'Thing', 'name' => 'Draft']));
    expect(schemaOf($this->get('/draft')->assertSee('noindex')))->toBe([]);
});

it('prints a title with quotes, markup and Cyrillic intact and harmless', function () {
    $title = 'Їжа "та" </script><script>alert(1)</script> & \'кава\'';
    $post = schemaPost(['title' => $title]);

    $response = $this->get($post->url(false));

    expect(schemaOf($response)['BlogPosting']['headline'])->toBe($title);
    $response->assertDontSee('<script>alert(1)', escape: false)->assertSee('Їжа', escape: false);
});

it('lets a module replace and remove a block', function () {
    Hata::publicMeta()->on('content.posts')->add('schema', fn (PageMeta $meta) => $meta
        ->schema('breadcrumbs', null)
        ->schema('article', ['@type' => 'NewsArticle', 'headline' => 'Mine']));

    expect(schemaOf($this->get(schemaPost()->url(false))))->toBe(['NewsArticle' => ['@type' => 'NewsArticle', 'headline' => 'Mine']]);
});

it('costs a page no query', function () {
    $type = new class extends PostsType
    {
        public bool $described = true;

        public function schemaType(): ?string
        {
            return $this->described ? parent::schemaType() : null;
        }
    };
    app(ContentTypes::class)->register($type);
    $post = schemaPost();
    $count = function () use ($post): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($post->url(false))->assertOk();

        return count(DB::getQueryLog());
    };

    $count();
    $described = $count();
    $type->described = false;

    expect($described)->toBe($count());
});

it('describes the way to a resource\'s record', function () {
    app(Resources::class)->register(new DealerResource);
    Dealer::create(['name' => 'North', 'slug' => 'north']);

    $steps = schemaOf($this->get('/dealers/north'))['BreadcrumbList']['itemListElement'];

    expect(array_column($steps, 'name'))->toHaveCount(2)->and($steps[0]['item'])->toBe(url('/dealers'))->and($steps[1])->toBe(['@type' => 'ListItem', 'position' => 2, 'name' => 'North']);
});
