<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Search\IndexText;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineSpec;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;

/**
 * Makers stored before their name was made searchable: an index that no longer says what the record holds.
 */
function staleMakers(int $count): void
{
    $now = now();

    foreach (array_chunk(range(1, $count), 250) as $numbers) {
        DB::table('fixture_makers')->insert(array_map(fn (int $number): array => [
            'name' => "Maker {$number}",
            'search_index' => 'stale',
            'created_at' => $now,
            'updated_at' => $now,
        ], $numbers));
    }
}

test('hata:resources-reindex-search rebuilds the index of every record of every resource, without touching their dates', function () {
    staleMakers(501);
    DB::table('fixture_machines')->insert(['name' => 'Drill X', 'search_index' => null, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
    $updatedAt = Machine::query()->value('updated_at');
    $this->travel(5)->minutes();

    $this->artisan('hata:resources-reindex-search')
        ->expectsOutputToContain('Updated the search index of 501 of 501 records of [makers].')
        ->expectsOutputToContain('Updated the search index of 1 of 1 records of [machines].')
        ->assertSuccessful();

    expect(Maker::query()->where('search_index', 'stale')->count())->toBe(0)
        ->and(Maker::query()->search('maker 501')->value('name'))->toBe('Maker 501')
        ->and(Machine::query()->value('search_index'))->toBe('drill x')
        ->and((string) Machine::query()->value('updated_at'))->toBe((string) $updatedAt);

    $this->artisan('hata:resources-reindex-search')
        ->expectsOutputToContain('Updated the search index of 0 of 501 records of [makers].')
        ->assertSuccessful();
});

test('hata:resources-reindex-search rebuilds one resource when given its key', function () {
    staleMakers(2);
    DB::table('fixture_machines')->insert(['name' => 'Drill X', 'search_index' => 'stale']);

    $this->artisan('hata:resources-reindex-search', ['resource' => 'makers'])
        ->expectsOutputToContain('Updated the search index of 2 of 2 records of [makers].')
        ->doesntExpectOutputToContain('[machines]')
        ->assertSuccessful();

    expect(Machine::query()->value('search_index'))->toBe('stale');
});

test('hata:resources-reindex-search goes through the model, whatever the resource\'s own query leaves out', function () {
    app(Resources::class)->register(new class extends MakerResource
    {
        public function key(): string
        {
            return 'german-makers';
        }

        public function getEloquentQuery(): Builder
        {
            return parent::getEloquentQuery()->where('country', 'DE');
        }
    });
    staleMakers(3);

    $this->artisan('hata:resources-reindex-search', ['resource' => 'german-makers'])
        ->expectsOutputToContain('Updated the search index of 3 of 3 records of [german-makers].')
        ->assertSuccessful();
});

test('hata:resources-reindex-search skips a resource whose model is not searchable, and refuses an unknown key', function () {
    app(Resources::class)->register(new class extends Resource
    {
        public static string $model = MachineSpec::class;

        public function key(): string
        {
            return 'specs';
        }

        public function form(): array
        {
            return [];
        }

        public function table(): array
        {
            return [];
        }
    });

    $this->artisan('hata:resources-reindex-search', ['resource' => 'specs'])
        ->expectsOutputToContain('Skipped [specs]: its model is not searchable.')
        ->assertSuccessful();

    $this->artisan('hata:resources-reindex-search', ['resource' => 'nothing'])
        ->expectsOutputToContain('Unknown resource [nothing].')
        ->assertFailed();
});

enum SearchIndexMachineModel: string
{
    case Lathe = 'lathe-x2';
}

test('a searchable column with an enum or a date cast keeps its text in the index', function () {
    $model = new class extends Machine
    {
        protected function casts(): array
        {
            return [...parent::casts(), 'model' => SearchIndexMachineModel::class];
        }
    };

    $resource = new class extends Resource
    {
        public static string $model = '';

        public function key(): string
        {
            return 'dated-machines';
        }

        public function form(): array
        {
            return [TextInput::make('name')->required()];
        }

        public function table(): array
        {
            return [
                TextColumn::make('name')->searchable(),
                TextColumn::make('model')->searchable(),
                TextColumn::make('released_on')->date()->searchable(),
            ];
        }
    };
    $resource::$model = $model::class;
    app(Resources::class)->register($resource);

    $machine = $model->newInstance()->forceFill(['name' => 'Drill', 'model' => SearchIndexMachineModel::Lathe, 'released_on' => '2026-03-15']);
    $machine->save();

    expect(ResourceForm::for($resource)->searchTexts($machine))->toBe([
        'name' => 'Drill',
        'model' => 'lathe-x2',
        'released_on' => $machine->getAttributes()['released_on'],
    ])
        ->and($machine->getAttributes()['released_on'])->toStartWith('2026-03-15');

    $this->artisan('hata:resources-reindex-search')->assertSuccessful();

    expect(DB::table('fixture_machines')->where('id', $machine->id)->value('search_index'))->toStartWith('drill lathe-x2 2026-03-15')
        ->and($model->newQuery()->search('2026-03')->pluck('id')->all())->toBe([$machine->id])
        ->and($model->newQuery()->search('LATHE')->pluck('id')->all())->toBe([$machine->id]);
});

test('the index of a record with long fields fits the column, on a save and on a reindex', function () {
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'wordy-machines';
        }

        public function form(): array
        {
            return [TextInput::make('name'), RichEditor::make('body')->searchable()];
        }

        public function table(): array
        {
            return [];
        }
    };
    seedRolesAndPermissions();
    app(Resources::class)->register($resource);
    $words = str_repeat('Слово ', 5000);

    $machine = app(SaveRecord::class)->handle(User::factory()->withRole('super-admin')->create(), $resource, null, ['name' => 'Drill', 'body' => "<p>{$words}</p>"]);

    $index = $machine->fresh()?->getAttribute('search_index');
    expect(mb_strlen($index))->toBeLessThanOrEqual(IndexText::FIELD_LIMIT)
        ->and($index)->toStartWith('слово слово');

    DB::table('fixture_machines')->update(['search_index' => 'stale']);
    $this->artisan('hata:resources-reindex-search', ['resource' => 'wordy-machines'])->assertSuccessful();

    expect($machine->fresh()?->getAttribute('search_index'))->toBe($index);
});

test('an index of many long fields is cut to the column\'s size, between characters', function () {
    $index = Machine::searchableText(array_fill(0, 60, str_repeat('Ї', IndexText::FIELD_LIMIT)));

    expect(strlen($index))->toBeLessThanOrEqual(IndexText::MAX_BYTES)->toBeGreaterThan(IndexText::MAX_BYTES - 4)
        ->and(mb_check_encoding($index, 'UTF-8'))->toBeTrue();

    DB::table('fixture_machines')->insert(['name' => 'Drill', 'search_index' => $index]);

    expect(Machine::query()->value('search_index'))->toBe($index);
});
