<?php

use Hata\Actions\Action;
use Hata\Actions\ActionPlace;
use Hata\Actions\BulkAction;
use Hata\Actions\Registry\ActionRegistries;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormCards;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilters;
use Hata\Support\Admin\Registry\TargetedRegistry;
use Tests\Fixtures\Resources\QuoteRequestResource;

/**
 * @return list<string>
 */
function resourceColumnKeys(string $target): array
{
    return array_map(fn (TableColumn $column): string => $column->key, app(TableColumns::class)->resolve($target)->all());
}

test('an entry under resources.* and one under resources.machines are both on the machines list, in order', function () {
    Hata::columns('resources.machines')->add(new TableColumn('power', 'Power', fn () => '1'));
    Hata::columns('resources.*')->add(new TableColumn('origin', 'Origin', fn () => 'UA'));

    expect(app(TableColumns::class)->chain('resources.machines'))->toBe(['resources.*', 'resources.machines'])
        ->and(resourceColumnKeys('resources.machines'))->toBe(['name', 'maker.name', 'status', 'featured', 'updated_at', 'removal', 'origin', 'power'])
        ->and(resourceColumnKeys('resources.makers'))->toBe(['name', 'country', 'status', 'machines_count', 'removal', 'origin'])
        ->and(resourceColumnKeys('users'))->not->toContain('origin', 'power')
        ->and(resourceColumnKeys('content.pages'))->not->toContain('origin', 'power');
});

test('every targeted registry accepts a resource target, existing or not yet', function (Closure $registry) {
    /** @var TargetedRegistry<*> $targeted */
    $targeted = $registry();
    $targeted->on(['resources.*', 'resources.machines', 'resources.quote-requests'])->remove('nothing');

    expect($targeted->targets())->toContain('resources.*', 'resources.machines', 'resources.quote-requests');
})->with([
    'columns' => fn () => app(TableColumns::class),
    'filters' => fn () => app(TableFilters::class),
    'record actions' => fn () => app(ActionRegistries::class)->for(ActionPlace::Record),
    'bulk actions' => fn () => app(ActionRegistries::class)->for(ActionPlace::Bulk),
    'form cards' => fn () => app(FormCards::class),
]);

test('a bad resource target is a registration mistake', function (string $target) {
    expect(fn () => Hata::columns($target))->toThrow(LogicException::class, "[{$target}]");
})->with(['resources.Bad', 'resources.', 'resources.a_b', 'resources.@x']);

test('hata:admin lists each resource with what its target resolves', function () {
    Hata::columns('resources.machines')->add(new TableColumn('horsepower', 'Horsepower', fn () => '1'));

    $this->artisan('hata:admin')
        ->expectsOutputToContain('Resources')
        ->expectsOutputToContain('List columns [resources.machines]')
        ->expectsOutputToContain('horsepower')
        ->assertSuccessful();
});

test('hata:admin lists a resource\'s own columns and Hata\'s actions, and names a resource that nothing targets', function () {
    app(Resources::class)->register(new QuoteRequestResource);
    Hata::recordActions('resources.makers')->add(Action::make('audit')->url(fn (): string => '/audit'));
    Hata::bulkActions('resources.makers')->add(BulkAction::make('tag')->action(fn () => null));
    Hata::columns('resources.quote-requests')->remove('status')->remove('removal');
    Hata::filters('resources.quote-requests')->remove('locale');

    $this->artisan('hata:admin')
        ->expectsOutputToContain('Resources')
        ->expectsOutputToContain('List columns [resources.makers]')
        ->expectsOutputToContain('machines_count')
        ->expectsOutputToContain('Record actions [resources.makers]')
        ->expectsOutputToContain('Bulk actions [resources.makers]')
        ->expectsOutputToContain('quote-requests: nothing registered')
        ->assertSuccessful();
});
