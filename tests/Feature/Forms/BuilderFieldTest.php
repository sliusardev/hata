<?php

use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\RowPlace;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;

/**
 * The design's builder: a hero (an image, a required title, a text and a button), a text block (rich text) and a FAQ
 * (a heading and rows of a question and an answer); `$question` adds rules to the question.
 *
 * @param  list<string>  $question
 */
function landingBuilder(array $question = []): Builder
{
    return Builder::make('content')->blocks([
        Block::make('hero')->icon('photo')->schema([
            MediaFile::make('image')->accept('image'),
            TextInput::make('title')->required(),
            Textarea::make('text'),
            Link::make('button'),
        ]),
        Block::make('text')->schema([RichEditor::make('text')]),
        Block::make('faq')->schema([
            TextInput::make('heading'),
            Repeater::make('items')->schema([TextInput::make('question')->rules($question), RichEditor::make('answer')])->maxItems(20),
        ]),
    ])->minItems(1)->maxItems(30)->collapsed()->cloneable()->searchable();
}

/**
 * The validation errors of the builder's form state, keyed by attribute; none when it passes.
 *
 * @param  list<mixed>  $state
 * @return array<string, list<string>>
 */
function builderErrors(Builder $builder, array $state): array
{
    try {
        Form::make([$builder], FormPlace::ContentType)->validateState(['content' => $state]);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

/**
 * The three blocks of the design's landing, as the form holds them.
 *
 * @return list<array<string, mixed>>
 */
function landingState(): array
{
    return landingBuilder()->toForm([
        ['type' => 'hero', 'data' => ['title' => 'Welcome']],
        ['type' => 'text', 'data' => ['text' => '<p>x</p>']],
        ['type' => 'faq', 'data' => ['heading' => 'FAQ', 'items' => [['question' => 'q', 'answer' => '<p>a</p>']]]],
    ]);
}

it('refuses a block name that is not a view file\'s, a name twice, and what a block may not hold', function (Closure $declare, string $message) {
    expect($declare)->toThrow(InvalidArgumentException::class, $message);
})->with([
    'an upper-case name' => [fn () => Builder::make('content')->blocks([Block::make('Hero')]), 'The block name [Hero] must be'],
    'a name twice' => [fn () => Builder::make('content')->blocks([Block::make('hero'), Block::make('hero')]), 'The block [hero] of the builder [content] is declared twice.'],
    'a builder in a block' => [fn () => Block::make('hero')->schema([Builder::make('inner')]), 'The field [inner] of the block [hero] cannot be in a block.'],
    'a menu in a block' => [fn () => Block::make('hero')->schema([MenuItems::make('menu')]), 'The field [menu] of the block [hero] cannot be in a block.'],
    'a repeater holding a repeater' => [fn () => Block::make('hero')->schema([Repeater::make('rows')->schema([Repeater::make('inner')])]), 'cannot be in a row'],
    'a field named like the row key' => [fn () => Block::make('hero')->schema([TextInput::make('_key')]), 'is named like the row key'],
    'a field twice' => [fn () => Block::make('hero')->schema([TextInput::make('a'), TextInput::make('a')]), 'The field [a] of the block [hero] is declared twice.'],
    'a shared field' => [fn () => Block::make('hero')->schema([TextInput::make('a')->shared()]), 'is shared'],
    'an aside field' => [fn () => Block::make('hero')->schema([TextInput::make('a')->aside()]), 'uses aside() (a block has no side column). Remove aside().'],
]);

it('stores each block as its type and its values, without keys and with clean rich text', function () {
    $builder = landingBuilder();
    $stored = $builder->toStorage([
        ['_key' => 'k1', 'type' => 'hero', 'data' => ['title' => ' A ']],
        ['_key' => 'k2', 'type' => 'text', 'data' => ['text' => '<p onclick="x()">x</p>']],
        ['_key' => 'k3', 'type' => 'faq', 'data' => ['items' => [['_key' => 'r1', 'question' => 'q', 'answer' => '<p>a</p>']]]],
    ]);

    expect(array_column($stored, 'type'))->toBe(['hero', 'text', 'faq'])
        ->and(array_map(array_keys(...), $stored))->each->toBe(['type', 'data'])
        ->and($stored[0]['data']['title'])->toBe('A')
        ->and(array_keys($stored[0]['data']))->toBe(['image', 'title', 'text', 'button'])
        ->and($stored[1]['data'])->toBe(['text' => '<p>x</p>'])
        ->and($stored[2]['data']['items'])->toBe([['question' => 'q', 'answer' => '<p>a</p>']]);
});

it('gives every block and every nested row a key in the form', function () {
    $form = landingState();

    expect(array_column($form, '_key'))->each->toBeString()->toHaveLength(10)
        ->and($form[2]['data']['items'][0]['_key'])->toBeString()->toHaveLength(10)
        ->and(landingBuilder()->nestedKeys($form))->toBe([$form[2]['data']['items'][0]['_key']]);
});

it('keeps a block of an unknown kind as it is stored, and drops what is no block', function () {
    $builder = landingBuilder();
    $pricing = ['type' => 'pricing', 'data' => ['x' => 1]];
    $form = $builder->toForm([$pricing, 'str', ['data' => []], ['type' => 'hero', 'data' => 'x'], null]);

    expect($form)->toHaveCount(2)
        ->and($form[0])->toBe(['_key' => $form[0]['_key'], ...$pricing])
        ->and($form[1]['type'])->toBe('hero')
        ->and($form[1]['data']['title'])->toBe('')
        ->and($builder->toStorage($form)[0])->toBe($pricing)
        ->and($builder->block('pricing'))->toBeNull()
        ->and($builder->countOf($form, 'hero'))->toBe(1);
});

it('validates each block by its kind\'s fields, at the block\'s own path', function () {
    $state = landingState();
    $state[0]['data']['title'] = '';
    $state[2]['data']['items'][0]['question'] = 'too long';

    $errors = builderErrors(landingBuilder(['max:5']), $state);

    expect(array_keys($errors))->toEqualCanonicalizing(['data.content.0.data.title', 'data.content.2.data.items.0.question']);
});

it('validates a block\'s link at the block\'s own path', function () {
    $state = landingState();
    $state[0]['data']['button'] = [...$state[0]['data']['button'], 'kind' => 'url', 'url' => ''];

    expect(array_keys(builderErrors(landingBuilder(), $state)))->toBe(['data.content.0.data.button.url']);
});

it('validates the number of blocks, and of each kind', function () {
    $builder = landingBuilder();
    $hero = fn (): array => $builder->toForm([['type' => 'hero', 'data' => ['title' => 'Hi']]])[0];

    expect(builderErrors($builder, []))->toHaveKey('data.content');

    $limited = Builder::make('content')->blocks([Block::make('hero')->maxItems(1)->schema([TextInput::make('title')])]);
    $errors = builderErrors($limited, [$hero(), $hero()]);

    expect($errors)->toHaveKey('data.content')
        ->and($errors['data.content'][0])->toContain('Hero')->toContain('1')
        ->and(builderErrors($limited, [$hero()]))->toBe([]);

    Lang::addLines(['hata_content.fields.content.blocks.hero.label' => 'Банер'], 'en');

    expect(builderErrors($limited, [$hero(), $hero()])['data.content'][0])->toContain('Банер');
});

it('lets a block of an unknown kind pass validation', function () {
    expect(builderErrors(landingBuilder(), landingBuilder()->toForm([['type' => 'pricing', 'data' => ['x' => 1]]])))->toBe([]);
});

it('gives the text of its blocks and their rows to the search index', function () {
    $stored = landingBuilder()->toStorage([
        ['type' => 'hero', 'data' => ['title' => ' A ']],
        ['type' => 'text', 'data' => ['text' => '<p onclick="x()">x</p>']],
        ['type' => 'faq', 'data' => ['items' => [['question' => 'q', 'answer' => '<p>a</p>']]]],
        ['type' => 'pricing', 'data' => ['text' => 'hidden']],
    ]);

    expect(landingBuilder()->searchText($stored))->toBe('A x q a');
});

it('names a block by its label(), its translation or its name, and sits nowhere but a form', function () {
    $hero = Block::make('hero_banner');

    expect($hero->labelFor(null, null))->toBe('Hero Banner')
        ->and($hero->labelFor(null, 'Банер'))->toBe('Банер')
        ->and((clone $hero)->label('Top')->labelFor(null, 'Банер'))->toBe('Top')
        ->and((clone $hero)->label(fn (?array $state): string => 'Hero · '.($state['title'] ?? ''))->labelFor(['title' => 'Hi'], null))->toBe('Hero · Hi')
        ->and((clone $hero)->label(fn (?array $state): array => [])->labelFor(null, 'Банер'))->toBe('Банер')
        ->and((clone $hero)->label(fn (?array $state): string => '')->labelFor(null, 'Банер'))->toBe('Банер')
        ->and((clone $hero)->label(fn (?array $state): bool => false)->labelFor(null, null))->toBe('Hero Banner')
        ->and((clone $hero)->label(fn (?array $state): mixed => null)->labelFor(null, null))->toBe('Hero Banner')
        ->and(landingBuilder()->canSitIn(RowPlace::Row))->toBeFalse()
        ->and(landingBuilder()->canSitIn(RowPlace::Block))->toBeFalse()
        ->and(landingBuilder()->canBeShared())->toBeFalse()
        ->and(landingBuilder()->usableInThemeSettings())->toBeFalse()
        ->and(landingBuilder()->view())->toBe('builder');
});

it('heads a block with its kind and its first text (rich text without its tags when it has no plain one), or the rows of its list', function () {
    $form = landingState();
    $form[2]['data']['heading'] = '';

    expect(landingBuilder()->itemHeader($form[0], 0))->toBe('Hero · Welcome')
        ->and(landingBuilder()->itemHeader($form[1], 1))->toBe('Text · x')
        ->and(landingBuilder()->itemHeader(['type' => 'text', 'data' => ['text' => '<h2>Why us</h2><p>We  work <strong>directly</strong></p>']], 1))->toBe('Text · Why us We work directly')
        ->and(landingBuilder()->itemHeader(['type' => 'text', 'data' => ['text' => '<p></p>']], 1))->toBe('Text')
        ->and(landingBuilder()->itemHeader($form[2], 2))->toBe('Faq · 1 row')
        ->and(landingBuilder()->itemHeader(['type' => 'pricing', 'data' => []], 3))->toBe('Unknown block (pricing)')
        ->and(landingBuilder()->itemHeader(['type' => 'faq', 'data' => ['heading' => '', 'items' => []]], 4))->toBe('Faq');
});

it('refuses a limit of no items, for a block and for the field', function (Closure $limit, string $message) {
    expect($limit)->toThrow(InvalidArgumentException::class, $message);
})->with([
    'block max 0' => [fn () => Block::make('hero')->maxItems(0), 'The block [hero] takes maxItems() of 1 or more, not 0.'],
    'field max 0' => [fn () => Builder::make('content')->maxItems(0), 'The field [content] takes maxItems() of 1 or more, not 0.'],
    'field min -1' => [fn () => Repeater::make('rows')->minItems(-1), 'The field [rows] takes minItems() of 0 or more, not -1.'],
]);
