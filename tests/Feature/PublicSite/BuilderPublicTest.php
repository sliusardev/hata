<?php

use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\Themes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Fixtures\Content\LandingType;
use Tests\Fixtures\Resources\BuilderMachineResource;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MakerResource;

/**
 * The landing type of the fixtures with two more kinds: `quote`, which the `blocks` theme has no view for, and
 * `broken`, whose view throws.
 */
function publicLandingType(): LandingType
{
    return new class extends LandingType
    {
        public function fields(): array
        {
            /** @var Builder $builder */
            $builder = parent::fields()[0];

            return [$builder->blocks([
                ...array_values($builder->blocks),
                Block::make('quote')->schema([TextInput::make('text')]),
                Block::make('broken')->schema([TextInput::make('title')]),
            ])];
        }
    };
}

/**
 * A published landing in English at `/landings/<slug>` whose builder holds the blocks as stored.
 *
 * @param  list<mixed>  $blocks
 */
function publicLanding(array $blocks, string $slug = 'home'): Entry
{
    return Entry::factory()->published()->create([
        'type' => 'landings', 'locale' => 'en', 'title' => 'Landing', 'slug' => $slug, 'path' => $slug,
        'fields' => ['content' => $blocks],
    ]);
}

/**
 * What the page's builder printed, without the whitespace between tags.
 */
function builderHtml(string $html): string
{
    preg_match('~<main data-test="builder">(.*?)</main>~s', $html, $match);

    return trim((string) preg_replace('~>\s+<~', '><', $match[1] ?? 'MISSING WRAPPER'));
}

/**
 * How many queries the closure runs.
 */
function builderQueries(Closure $run): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $run();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

beforeEach(function () {
    LandingType::$collapsed = true;
    app(ContentTypes::class)->register(publicLandingType());
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
        'theme' => 'blocks',
    ]);

    config(['app.debug' => false]);
});

it('draws the blocks in their stored order through the theme\'s views, a field\'s own folder first', function () {
    $hero = Media::factory()->image()->create();
    publicLanding([
        ['type' => 'text', 'data' => ['text' => '<p>Intro <strong>text</strong></p>']],
        ['type' => 'hero', 'data' => ['title' => 'Welcome', 'image' => $hero->id, 'text' => null, 'button' => null]],
        ['type' => 'faq', 'data' => ['heading' => 'FAQ', 'items' => [
            ['question' => 'Where?', 'answer' => '<p>Here</p>', 'photos' => []],
            ['question' => 'When?', 'answer' => '<p>Now</p>', 'photos' => []],
        ]]],
    ]);

    $html = $this->get('/landings/home')->assertOk()->assertSee('<h1>Landing</h1>', escape: false)->getContent();

    expect(builderHtml($html))->toBe(
        '<section data-block="text-0-first" data-record="Landing"><p>Intro <strong>text</strong></p></section>'
        .'<section data-block="hero-1"><h2>Welcome</h2><img src="'.$hero->url().'"></section>'
        .'<section data-block="faq-2-last"><h3>FAQ</h3><dl><dt>Where?</dt><dd><p>Here</p></dd></dl><dl><dt>When?</dt><dd><p>Now</p></dd></dl></section>'
    );
});

it('prints nothing for a kind without a view, and a comment naming the file while debugging', function () {
    $landing = publicLanding([
        ['type' => 'quote', 'data' => ['text' => 'Quoted']],
        ['type' => 'hero', 'data' => ['title' => 'Welcome']],
    ]);

    expect(builderHtml($this->get('/landings/home')->assertOk()->getContent()))
        ->toBe('<section data-block="hero-0-first-last"><h2>Welcome</h2></section>');

    config(['app.debug' => true]);

    expect(builderHtml('<main data-test="builder">'.Hata::builder($landing, 'content').'</main>'))
        ->toBe('<!-- hata: no view builder/quote --><section data-block="hero-0-first-last"><h2>Welcome</h2></section>');
});

it('numbers only the blocks drawn, so the last one drawn is last when the final block has no view', function () {
    publicLanding([
        ['type' => 'hero', 'data' => ['title' => 'One']],
        ['type' => 'quote', 'data' => ['text' => 'Quoted']],
        ['type' => 'hero', 'data' => ['title' => 'Two']],
        ['type' => 'quote', 'data' => ['text' => 'Last']],
    ]);

    expect(builderHtml($this->get('/landings/home')->assertOk()->getContent()))->toBe(
        '<section data-block="hero-0-first"><h2>One</h2></section><section data-block="hero-1-last"><h2>Two</h2></section>'
    );
});

it('skips a block of an unknown kind and an item that is not a block, leaving them out of the numbering', function () {
    publicLanding([
        'a string',
        ['data' => ['title' => 'No type']],
        ['type' => 'pricing', 'data' => ['title' => 'Gone']],
        ['type' => 'hero', 'data' => 'not a map'],
        ['type' => 'hero', 'data' => ['title' => 'Kept']],
        ['type' => 'faq', 'data' => ['heading' => 'Empty', 'items' => null]],
    ]);

    expect(builderHtml($this->get('/landings/home')->assertOk()->getContent()))->toBe(
        '<section data-block="hero-0-first"><h2>Kept</h2></section>'
        .'<section data-block="faq-1-last"><h3>Empty</h3></section>'
    );
});

it('draws the other blocks and answers 200 when a block\'s view throws, and reports the view', function () {
    Log::spy();
    publicLanding([
        ['type' => 'hero', 'data' => ['title' => 'Before']],
        ['type' => 'broken', 'data' => ['title' => 'Boom']],
        ['type' => 'hero', 'data' => ['title' => 'After']],
    ]);

    $html = $this->get('/landings/home')->assertOk()->assertSee('<h1>Landing</h1>', escape: false)->getContent();

    expect(builderHtml($html))->toBe('<section data-block="hero-0-first"><h2>Before</h2></section><section data-block="hero-2-last"><h2>After</h2></section>')
        ->and($html)->toContain('data-test="position-footer"');

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'theme::builder.broken') && str_contains($message, 'Broken builder block.'))->once();
});

it('runs no query for a record without blocks and one for the files of every block', function () {
    [$hero, $inline, $photo] = Media::factory()->image()->count(3)->create()->all();
    $empty = publicLanding([], 'empty');
    $full = publicLanding([
        ['type' => 'hero', 'data' => ['title' => 'Welcome', 'image' => $hero->id]],
        ['type' => 'text', 'data' => ['text' => '<p>See</p><img src="/x.jpg" data-media-id="'.$inline->id.'">']],
        ['type' => 'faq', 'data' => ['heading' => 'FAQ', 'items' => [['question' => 'Where?', 'answer' => '<p>Here</p>', 'photos' => [$photo->id]]]]],
    ], 'full');
    app(Themes::class)->inUse();
    app(ContentLocales::class)->current();

    $html = '';

    expect(builderQueries(fn () => Hata::builder($empty, 'content')))->toBe(0)
        ->and(builderQueries(function () use ($full, &$html): void {
            $html = (string) Hata::builder($full, 'content');
        }))->toBe(1)
        ->and($html)->toContain('<img src="'.$hero->url().'">')
        ->and($html)->toContain($inline->url())
        ->and($html)->toContain('<img src="'.$photo->url().'">');
});

it('resolves a link in a block through the links\' batch', function () {
    $about = Entry::factory()->published()->create(['type' => 'pages', 'locale' => 'en', 'title' => 'About us', 'slug' => 'about', 'path' => 'about']);
    publicLanding([['type' => 'hero', 'data' => ['title' => 'Welcome', 'button' => ['kind' => 'entry', 'group' => $about->entry_group_id]]]]);

    expect(builderHtml($this->get('/landings/home')->assertOk()->getContent()))
        ->toBe('<section data-block="hero-0-first-last"><h2>Welcome</h2><a href="'.url('/about').'">About us</a></section>');
});

it('draws nothing for a field that is not a builder, and says so while debugging', function () {
    $landing = publicLanding([['type' => 'hero', 'data' => ['title' => 'Welcome']]]);
    $page = Entry::factory()->published()->create(['type' => 'pages', 'locale' => 'en', 'title' => 'About', 'slug' => 'about', 'path' => 'about']);

    expect((string) Hata::builder($landing, 'title'))->toBe('')
        ->and((string) Hata::builder($landing, 'missing'))->toBe('')
        ->and((string) Hata::builder($page, 'content'))->toBe('');

    config(['app.debug' => true]);

    expect(fn () => Hata::builder($landing, 'title'))->toThrow(InvalidArgumentException::class, '[title]');
});

it('draws a resource\'s record\'s builder from its attribute', function () {
    withBootConfig($this, ['hata.resources' => [MakerResource::class, BuilderMachineResource::class]], function () {
        config(['app.debug' => false]);
        $image = Media::factory()->image()->create();
        $machine = Machine::query()->forceCreate(['name' => 'Drill', 'gallery' => [
            ['type' => 'hero', 'data' => ['title' => 'Drill X', 'image' => $image->id]],
            ['type' => 'faq', 'data' => ['heading' => 'Questions', 'items' => [['question' => 'Power?', 'answer' => '<p>2 kW</p>']]]],
        ]]);

        expect(str_replace(["\n", '> <'], ['', '><'], (string) Hata::builder($machine, 'gallery')))->toBe(
            '<section data-block="hero-0-first"><h2>Drill X</h2><img src="'.$image->url().'"></section>'
            .'<section data-block="faq-1-last"><h3>Questions</h3><dl><dt>Power?</dt><dd><p>2 kW</p></dd></dl></section>'
        )->and((string) Hata::builder($machine, 'name'))->toBe('')
            ->and((string) Hata::builder((new Machine)->forceFill(['name' => 'New']), 'gallery'))->toBe('');
    });
});
