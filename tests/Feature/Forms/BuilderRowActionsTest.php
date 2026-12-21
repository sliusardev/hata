<?php

use App\Models\User;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Pages\TabbedFormPage;

/**
 * The tabbed form page, filled with `$state` when a test gives one.
 */
class BuilderRowActionsPage extends TabbedFormPage
{
    /**
     * @var array<string, mixed>|null
     */
    public static ?array $state = null;

    public function mount(): void
    {
        if (self::$state !== null) {
            $this->form->fill(self::$state);
        }
    }
}

/**
 * The page with a cloneable builder `content` of at most five blocks: a hero (two at most, its title "Hello" by
 * default), a text and a FAQ (a heading and rows of a question and an answer), filled with a hero, a text and a FAQ
 * of two rows, and a block of a kind it does not declare when `$unknown`.
 */
function builderPage(bool $unknown = false): Testable
{
    TabbedFormPage::$components = [
        Builder::make('content')->blocks([
            Block::make('hero')->maxItems(2)->schema([TextInput::make('title')->default('Hello'), TextInput::make('text')]),
            Block::make('text')->schema([RichEditor::make('text')]),
            Block::make('faq')->schema([
                TextInput::make('heading'),
                Repeater::make('items')->schema([TextInput::make('question'), RichEditor::make('answer')]),
            ]),
        ])->maxItems(5)->cloneable(),
    ];
    BuilderRowActionsPage::$state = ['content' => [
        ['type' => 'hero', 'data' => ['title' => 'Welcome']],
        ['type' => 'text', 'data' => ['text' => '<p>Body</p>']],
        ['type' => 'faq', 'data' => ['heading' => 'FAQ', 'items' => [['question' => 'One?', 'answer' => '<p>1</p>'], ['question' => 'Two?', 'answer' => '<p>2</p>']]]],
        ...($unknown ? [['type' => 'pricing', 'data' => ['plans' => 3]]] : []),
    ]];

    Hata::pages()->add(BuilderRowActionsPage::class);

    return Livewire::test(BuilderRowActionsPage::class);
}

/**
 * A form value without its keys, at every level.
 */
function withoutKeys(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }

    unset($value['_key']);

    return array_map(withoutKeys(...), $value);
}

beforeEach(function () {
    seedRolesAndPermissions();
    TabbedFormPage::$configure = null;
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'tabbed-form.view'])->create());
});

afterEach(function () {
    TabbedFormPage::$components = null;
    BuilderRowActionsPage::$state = null;
});

it('adds an open block of the kind asked for, with its fields\' defaults', function () {
    $page = builderPage()->rowAction('add', 'content', null, ['type' => 'hero']);
    $hero = $page->get('data.content.3');

    expect($hero['type'])->toBe('hero')
        ->and($hero['_key'])->toBeString()->toHaveLength(10)
        ->and($hero['data'])->toBe(['title' => 'Hello', 'text' => ''])
        ->and($page->get('foldedRows'))->not->toHaveKey($hero['_key']);

    $page->assertSeeHtml('data-test="field-content-3-title"');
});

it('adds no block without a declared kind, and none past the kind\'s maxItems()', function (array $arguments) {
    $page = builderPage();
    $before = $page->get('data');

    $page->rowAction('add', ...$arguments)->assertOk();

    expect($page->get('data'))->toBe($before);
})->with([
    'no kind' => [['content']],
    'a kind the builder does not declare' => [['content', 'nope']],
]);

it('stops at a kind\'s maxItems() and at the builder\'s', function () {
    $page = builderPage()->rowAction('add', 'content', null, ['type' => 'hero'])->rowAction('add', 'content', null, ['type' => 'hero']);

    expect(array_column($page->get('data.content'), 'type'))->toBe(['hero', 'text', 'faq', 'hero']);

    $page->rowAction('add', 'content', null, ['type' => 'text'])->rowAction('add', 'content', null, ['type' => 'text']);

    expect($page->get('data.content'))->toHaveCount(5);
});

it('adds a row to a block\'s list by its path, and refuses a block without one or past the end', function () {
    $page = builderPage()->rowAction('add', 'content.2.items');

    expect($page->get('data.content.2.data.items'))->toHaveCount(3)
        ->and($page->get('data.content.2.data.items.2'))->toMatchArray(['question' => '', 'answer' => '']);

    foreach (['content.0.items', 'content.9.items', 'content.2.data.items'] as $path) {
        Livewire::test(BuilderRowActionsPage::class)->rowAction('add', $path)->assertNotFound();
    }
});

it('duplicates a block with new keys at both levels, its rows folded', function () {
    $page = builderPage()->rowAction('clone', 'content', 2);
    [$faq, $copy] = [$page->get('data.content.2'), $page->get('data.content.3')];
    $rowKeys = array_column($copy['data']['items'], '_key');

    expect(withoutKeys($copy))->toBe(withoutKeys($faq))
        ->and($copy['_key'])->not->toBe($faq['_key'])
        ->and(array_intersect($rowKeys, array_column($faq['data']['items'], '_key')))->toBe([])
        ->and($page->get('foldedRows'))->toHaveKeys($rowKeys)->not->toHaveKey($copy['_key']);
});

it('moves and removes a block of an unknown kind, and never duplicates it', function () {
    $page = builderPage(unknown: true)
        ->assertSeeText(__('hata::content.form.builder.unknown', ['type' => 'pricing']))
        ->assertDontSeeHtml('data-test="builder-content-clone-3"')
        ->rowAction('clone', 'content', 3);

    expect($page->get('data.content'))->toHaveCount(4);

    $page->rowAction('reorder', 'content', 3, ['position' => 2]);

    expect(array_column($page->get('data.content'), 'type'))->toBe(['hero', 'text', 'pricing', 'faq'])
        ->and($page->get('data.content.2.data'))->toBe(['plans' => 3]);

    $page->rowAction('delete', 'content', 2);

    expect(array_column($page->get('data.content'), 'type'))->toBe(['hero', 'text', 'faq']);
});

/**
 * The builder page with the FAQ's rows, its list inside a block, reorderable or not on each level.
 */
function reorderBuilderPage(bool $outer, bool $inner): Testable
{
    TabbedFormPage::$components = [
        Builder::make('content')->blocks([
            Block::make('hero')->schema([TextInput::make('title')]),
            Block::make('faq')->schema([
                Repeater::make('items')->schema([TextInput::make('question')])->reorderable($inner),
            ]),
        ])->reorderable($outer),
    ];
    BuilderRowActionsPage::$state = ['content' => [
        ['type' => 'hero', 'data' => ['title' => 'Welcome']],
        ['type' => 'faq', 'data' => ['items' => [['question' => 'One?'], ['question' => 'Two?'], ['question' => 'Three?']]]],
    ]];

    if (! Hata::pages()->has('tabbed-form')) {
        Hata::pages()->add(BuilderRowActionsPage::class);
    }

    return Livewire::test(BuilderRowActionsPage::class);
}

it('moves a block to the place it was dropped, by its key or its index, on a Hata page\'s form', function () {
    $page = builderPage();
    $faqKey = $page->get('data.content.2._key');

    $page->rowAction('reorder', 'content', $faqKey, ['position' => 0]);

    expect(array_column($page->get('data.content'), 'type'))->toBe(['faq', 'hero', 'text']);

    $page->rowAction('reorder', 'content', 0, ['position' => 2]);

    expect(array_column($page->get('data.content'), 'type'))->toBe(['hero', 'text', 'faq']);
});

it('moves a row of a list inside a block by the list\'s path', function () {
    $page = builderPage()->rowAction('reorder', 'content.2.items', 1, ['position' => 0]);

    expect(array_column($page->get('data.content.2.data.items'), 'question'))->toBe(['Two?', 'One?']);

    $key = $page->get('data.content.2.data.items.1._key');
    $page->rowAction('reorder', 'content.2.items', $key, ['position' => 0]);

    expect(array_column($page->get('data.content.2.data.items'), 'question'))->toBe(['One?', 'Two?']);
});

it('lets each level reorder on its own: a block\'s rows move while the builder does not, and the reverse', function () {
    reorderBuilderPage(outer: false, inner: true)->rowAction('reorder', 'content', 1, ['position' => 0])->assertForbidden();
    $page = reorderBuilderPage(outer: false, inner: true)
        ->rowAction('reorder', 'content.1.items', 2, ['position' => 0]);

    expect(array_column($page->get('data.content'), 'type'))->toBe(['hero', 'faq'])
        ->and(array_column($page->get('data.content.1.data.items'), 'question'))->toBe(['Three?', 'One?', 'Two?']);

    reorderBuilderPage(outer: true, inner: false)->rowAction('reorder', 'content.1.items', 2, ['position' => 0])->assertForbidden();
    $page = reorderBuilderPage(outer: true, inner: false)
        ->rowAction('reorder', 'content', 1, ['position' => 0]);

    expect(array_column($page->get('data.content'), 'type'))->toBe(['faq', 'hero'])
        ->and(array_column($page->get('data.content.0.data.items'), 'question'))->toBe(['One?', 'Two?', 'Three?']);
});
