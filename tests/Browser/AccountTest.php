<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('asks for the current password only while another address is typed', function () {
    $user = User::factory()->create(['email' => 'old@example.com', 'password' => Hash::make('password')]);
    $this->actingAs($user);

    $page = visit('/settings/profile')->assertNoJavaScriptErrors();
    $page->assertMissing('[data-test="field-current_password"]')
        ->fill('[data-test="field-email"] input', 'new@example.com')
        ->assertVisible('[data-test="field-current_password"]')
        ->fill('[data-test="field-email"] input', 'old@example.com')
        ->assertMissing('[data-test="field-current_password"]')
        ->fill('[data-test="field-email"] input', 'new@example.com')
        ->fill('[data-test="field-current_password"] input', 'password')
        ->click('[data-test="save-page"]')
        ->assertSee(__('hata::settings.profile.saved'))
        ->assertMissing('[data-test="field-current_password"]');

    expect($user->fresh()->email)->toBe('new@example.com');
});

it('leads from an open Security page to the confirmation once it has expired', function () {
    $this->actingAs(User::factory()->create(['password' => Hash::make('password')]));
    session(['auth.password_confirmed_at' => time()]);

    $page = visit('/settings/security')->assertSee(__('hata::settings.security.password_heading'));
    config(['auth.password_timeout' => -1]);

    $page->fill('[data-test="field-current_password"] input', 'password')
        ->click('[data-test="save-page"]')
        ->assertPathIs('/user/confirm-password');
});
