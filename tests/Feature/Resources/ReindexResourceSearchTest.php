<?php

use Hata\Resources\Resource;
use Hata\Resources\Resources;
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
