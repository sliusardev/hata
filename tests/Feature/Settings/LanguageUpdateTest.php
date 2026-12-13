<?php

use App\Models\User;
use Hata\Livewire\Account\LanguagePage;
use Hata\Support\Toast;
use Livewire\Livewire;

test('language page is displayed', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('account.language'))->assertOk();
});

test('guests are redirected from the language page to the login page', function () {
    $this->get(route('account.language'))->assertRedirect(route('login'));
});

test('language can be updated', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $this->actingAs($user);

    $response = Livewire::test(LanguagePage::class)
        ->set('data.locale', 'uk')
        ->call('save');

    $response->assertHasNoErrors()->assertRedirect(route('account.language'));
    expect($user->refresh()->locale)->toBe('uk')
        ->and(session(Toast::SESSION_KEY))->toBe(['text' => 'Мову змінено.', 'variant' => 'success']);
});

test('the interface switches to the new language right after saving', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $this->actingAs($user);

    Livewire::test(LanguagePage::class)->set('data.locale', 'uk')->call('save');

    $this->get(route('account.language'))
        ->assertOk()
        ->assertSee('<html lang="uk"', escape: false)
        ->assertSee('Мова інтерфейсу')
        ->assertSee('Мову змінено.');
});

test('language must be one of the available locales', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $this->actingAs($user);

    $response = Livewire::test(LanguagePage::class)
        ->set('data.locale', 'xx')
        ->call('save');

    $response->assertHasErrors(['data.locale' => 'in']);
    expect($user->refresh()->locale)->toBe('en');
});
