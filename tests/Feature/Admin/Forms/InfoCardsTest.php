<?php

use App\Models\User;
use Hata\Hata;
use Hata\Livewire\Account\ProfilePage;
use Hata\Models\Entry;
use Hata\Support\Admin\Forms\FormCard;
use Hata\Support\Admin\Forms\FormCards;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Admin\Forms\FormExtensions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Forms\SubtitleExtension;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    seedRolesAndPermissions();
    SubtitleExtension::register();
});

function infoCard(string $area = 'main', string|Closure|null $permission = null, string $key = 'stock'): FormCard
{
    return FormCard::info($key, 'form-fixtures::info', area: $area, permission: $permission);
}

function infoCardsAdmin(): User
{
    $user = User::factory()->withRole('admin')->create();
    test()->actingAs($user);

    return $user;
}

function infoCardsMachine(): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => 'Extruder'])->save();

    return $machine;
}

/**
 * The HTML of each form the cards reach, on create (`$record` null) and on edit.
 *
 * @return array<string, array{0: string, 1: Closure(): string, 2: string|null}> target, render, expected record key
 */
function infoCardForms(): array
{
    return [
        'content.pages create' => ['content.pages', fn () => Livewire::test('hata::admin.resources.create', ['resource' => 'pages'])->html(), null],
        'content.* edit' => ['content.*', function () {
            $entry = Entry::factory()->create(['type' => 'pages', 'locale' => 'en']);
            test()->infoRecord = (string) $entry->id;

            return Livewire::test('hata::admin.resources.edit', ['resource' => 'pages', 'record' => $entry->id])->html();
        }, 'record'],
        'resources.machines create' => ['resources.machines', fn () => Livewire::test('hata::admin.resources.create', ['resource' => 'machines'])->html(), null],
        'resources.machines edit' => ['resources.machines', function () {
            $machine = infoCardsMachine();
            test()->infoRecord = (string) $machine->id;

            return Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id])->html();
        }, 'record'],
        'users create' => ['resources.users', fn () => Livewire::test('hata::admin.resources.create', ['resource' => 'users'])->html(), null],
        'users edit' => ['resources.users', function () {
            $user = User::factory()->create();
            test()->infoRecord = (string) $user->id;

            return Livewire::test('hata::admin.resources.edit', ['resource' => 'users', 'record' => $user->id])->html();
        }, 'record'],
        'profile' => ['profile', fn () => Livewire::test(ProfilePage::class)->html(), 'actor'],
    ];
}

test('an info card renders on every form, with the record on edit and none on create', function (string $form) {
    $user = infoCardsAdmin();
    [$target, $render, $record] = infoCardForms()[$form];
    Hata::formCards($target)->add(infoCard());

    $html = $render();
    $expected = match ($record) {
        null => 'none',
        'actor' => (string) $user->id,
        default => test()->infoRecord,
    };
    $concrete = $target === 'content.*' ? 'content.pages' : $target;

    expect($html)->toContain('data-test="form-card-stock"')
        ->toContain("Target {$concrete}; record {$expected}; ".($record === null ? 'creating' : 'editing'))
        ->not->toContain('extensions.stock');
})->with(array_keys(infoCardForms()));

test('an info card renders on registration, with no record', function () {
    config(['hata.panel.registration_enabled' => true]);
    Hata::formCards('register')->add(infoCard());

    $this->get(route('register'))->assertOk()
        ->assertSee('data-test="form-card-stock"', false)
        ->assertSee('Target register; record none; creating; language none.');
});

test('the entry form tells an info card the record\'s language', function () {
    infoCardsAdmin();
    Hata::formCards('content.pages')->add(infoCard());

    expect(Livewire::test('hata::admin.resources.create', ['resource' => 'pages'])->html())->toContain('language en.');
});

test('an info card\'s permission hides it', function () {
    infoCardsAdmin();
    Hata::formCards('resources.users')
        ->add(infoCard(permission: 'nobody.has-this'))
        ->add(infoCard(permission: fn (?object $actor, FormContext $context): bool => false, key: 'closed'))
        ->add(infoCard(permission: 'users.view', key: 'open'));

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'users'])->html();

    expect($html)->not->toContain('data-test="form-card-stock"')
        ->not->toContain('data-test="form-card-closed"')
        ->toContain('data-test="form-card-open"');
});

test('the top area draws before the form\'s own fields', function (string $target, Closure $render, string $firstField) {
    infoCardsAdmin();
    Hata::formCards($target)->add(infoCard('top'));
    Hata::formCards($target)->add(infoCard('main', key: 'below'));

    $html = $render();
    $top = strpos($html, 'data-test="form-card-stock"');

    expect($top)->toBeInt()
        ->toBeLessThan(strpos($html, $firstField))
        ->toBeLessThan(strpos($html, 'data-test="form-card-below"'));
})->with([
    'entry' => ['content.pages', fn () => Livewire::test('hata::admin.resources.create', ['resource' => 'pages'])->html(), 'wire:model="data.title"'],
    'resource' => ['resources.machines', fn () => Livewire::test('hata::admin.resources.create', ['resource' => 'machines'])->html(), 'wire:model="data.name"'],
    'user' => ['resources.users', fn () => Livewire::test('hata::admin.resources.create', ['resource' => 'users'])->html(), 'wire:model="data.name"'],
    'profile' => ['profile', fn () => Livewire::test(ProfilePage::class)->html(), 'wire:model="data.name"'],
    'register' => ['register', function () {
        config(['hata.panel.registration_enabled' => true]);
        auth()->logout();

        return (string) test()->get(route('register'))->getContent();
    }, 'name="name"'],
]);

test('an info card never enters the form\'s values, validation or save', function () {
    $context = new FormContext('resources.users', null, null, true);
    $cards = [infoCard(), new FormCard('subtitle', SubtitleExtension::class)];
    $extensions = app(FormExtensions::class);

    expect($extensions->rules($cards, $context))->toBe(['extensions.subtitle.text' => ['required', 'string', 'max:50']])
        ->and(array_keys($extensions->fill([infoCard()], null, $context)))->toBe([]);

    $extensions->save([infoCard()], new User, ['stock' => ['anything' => 'x']], $context);
});

test('a save with an info card behaves and costs as one without it', function () {
    infoCardsAdmin();
    $machine = infoCardsMachine();

    $save = function (string $name) use ($machine): int {
        $form = Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id])->set('data.name', $name);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $form->call('save')->assertHasNoErrors();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $without = $save('Lathe');
    Hata::formCards('resources.machines')->add(infoCard())->add(infoCard('side', key: 'aside'));
    $with = $save('Drill');

    expect($with)->toBe($without)->and($machine->fresh()?->name)->toBe('Drill');
});

test('a form card refuses an unknown area, and needs an extension or a view', function () {
    expect(fn () => new FormCard('stock', SubtitleExtension::class, area: 'footer'))
        ->toThrow(InvalidArgumentException::class, 'The form card [stock] has the area [footer]: a form card is in top, main, side-top, side or modal.')
        ->and(fn () => FormCard::info('stock', 'form-fixtures::info', area: 'bottom'))->toThrow(InvalidArgumentException::class, 'area [bottom]')
        ->and(fn () => new FormCard('stock'))->toThrow(InvalidArgumentException::class, 'needs an extension or, made with FormCard::info(), a view')
        ->and(fn () => new FormCard('stock', SubtitleExtension::class, view: 'form-fixtures::info'))->toThrow(InvalidArgumentException::class);
});

test('an info card is changed and removed through the registry, and hata:admin lists it as one', function () {
    Hata::formCards('resources.users')->add(infoCard())->add(infoCard(key: 'gone'))->modify('stock', fn (FormCard $card) => $card->with(area: 'top', order: 5))->remove('gone');

    $cards = app(FormCards::class)->for(new FormContext('resources.users', null, null, true));

    expect($cards)->toHaveCount(1)
        ->and($cards[0]->area)->toBe('top')
        ->and($cards[0]->isInfo())->toBeTrue();

    $this->artisan('hata:admin')
        ->expectsOutputToContain('info card [form-fixtures::info] in [top]')
        ->assertSuccessful();
});
