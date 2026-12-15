<?php

use App\Models\User;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Content\LandingType;
use Tests\Fixtures\Resources\BuilderMachineResource;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MakerResource;

/**
 * The fixture landing type with its builder searchable or not, or with a searchable repeater of questions and
 * answers in its place.
 */
function searchLandingType(string $field = 'builder', bool $searchable = true): LandingType
{
    return new class($field, $searchable) extends LandingType
    {
        public function __construct(private readonly string $field, private readonly bool $searched) {}

        public function fields(): array
        {
            if ($this->field === 'repeater') {
                $rows = Repeater::make('content')->schema([TextInput::make('question'), RichEditor::make('answer')]);

                return [$this->searched ? $rows->searchable() : $rows];
            }

            /** @var Builder $builder */
            $builder = parent::fields()[0];
            $builder->isSearchable = $this->searched;

            return [$builder];
        }
    };
}

/**
 * A landing saved through the resource engine, as the admin form saves it.
 *
 * @param  list<mixed>  $content
 */
function searchLanding(User $actor, array $content): Entry
{
    return saveEntry($actor, 'landings', 'en', [
        'title' => 'Landing', 'slug' => 'landing', 'parent_id' => null, 'author_id' => null, 'image_id' => null,
        'status' => 'published', 'published_at' => null, 'excerpt' => null, 'seo_title' => null,
        'seo_description' => null, 'body' => null, 'fields' => ['content' => $content],
    ]);
}

/**
 * The design's landing: a hero, a text block and a FAQ, and a block of a kind no longer declared.
 *
 * @return list<array<string, mixed>>
 */
function searchLandingBlocks(): array
{
    return [
        ['type' => 'hero', 'data' => ['title' => 'Sunrise welcome', 'text' => null]],
        ['type' => 'text', 'data' => ['text' => '<p>Glacier <strong>water</strong></p>']],
        ['type' => 'faq', 'data' => ['heading' => 'Questions', 'items' => [['question' => 'Where?', 'answer' => '<p>Behind the lighthouse</p>']]]],
        ['type' => 'pricing', 'data' => ['title' => 'Forgotten tariff']],
    ];
}

/**
 * @return list<string>
 */
function landingsFound(string $term): array
{
    return Entry::query()->where('type', 'landings')->search($term)->pluck('title')->all();
}

beforeEach(function () {
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->admin = User::factory()->withRole(SystemRole::SuperAdmin->value)->create();
});

it('finds a record in the admin list by a word of a hero\'s title, of a text block and of a nested answer, never of an unknown kind', function () {
    app(ContentTypes::class)->register(searchLandingType());
    searchLanding($this->admin, searchLandingBlocks());
    $this->actingAs($this->admin);

    foreach (['sunrise', 'glacier', 'lighthouse'] as $word) {
        Livewire::test('hata::admin.resources.index', ['resource' => 'landings'])->set('search', $word)->assertSee('/landings/landing');
    }

    Livewire::test('hata::admin.resources.index', ['resource' => 'landings'])->set('search', 'tariff')->assertDontSee('/landings/landing');

    expect(landingsFound('tariff'))->toBe([])
        ->and(landingsFound('strong'))->toBe([])
        ->and(landingsFound('behind the lighthouse'))->toBe(['Landing']);
});

it('does not search a builder that is not searchable', function () {
    app(ContentTypes::class)->register(searchLandingType(searchable: false));
    searchLanding($this->admin, searchLandingBlocks());

    expect(landingsFound('sunrise'))->toBe([])->and(landingsFound('landing'))->toBe(['Landing']);
});

it('fills the index of a record saved before the builder was searchable with hata:content-reindex-search', function () {
    app(ContentTypes::class)->register(searchLandingType());
    searchLanding($this->admin, searchLandingBlocks());
    DB::table('entries')->update(['search_index' => 'stale']);

    expect(landingsFound('glacier'))->toBe([]);

    $this->artisan('hata:content-reindex-search')->assertSuccessful();

    expect(landingsFound('glacier'))->toBe(['Landing'])->and(landingsFound('lighthouse'))->toBe(['Landing']);
});

it('searches a searchable repeater by its rows\' text', function () {
    app(ContentTypes::class)->register(searchLandingType('repeater'));
    searchLanding($this->admin, [['question' => 'Opening hours?', 'answer' => '<p>From <em>dawn</em></p>']]);

    expect(landingsFound('opening'))->toBe(['Landing'])->and(landingsFound('dawn'))->toBe(['Landing']);
});

it('searches a resource\'s builder through its model\'s index', function () {
    withBootConfig($this, ['hata.resources' => [MakerResource::class, BuilderMachineResource::class]], function () {
        DB::table('fixture_machines')->insert(['name' => 'Drill', 'gallery' => json_encode([
            ['type' => 'hero', 'data' => ['title' => 'Torque monster']],
            ['type' => 'faq', 'data' => ['heading' => 'FAQ', 'items' => [['question' => 'Noise?', 'answer' => '<p>Whisper quiet</p>']]]],
            ['type' => 'gone', 'data' => ['title' => 'Hidden kind']],
        ])]);

        $this->artisan('hata:resources-reindex-search', ['resource' => 'machines'])->assertSuccessful();

        expect(Machine::query()->search('torque')->pluck('name')->all())->toBe(['Drill'])
            ->and(Machine::query()->search('whisper')->pluck('name')->all())->toBe(['Drill'])
            ->and(Machine::query()->search('hidden')->pluck('name')->all())->toBe([]);
    });
});
