<?php

use App\Models\User;
use Hata\Models\Entry;
use Hata\Support\Settings\SiteSettings;

beforeEach(function () {
    seedRolesAndPermissions();

    app(SiteSettings::class)->put(['color_scheme' => 'custom', 'color_accent' => '#8a1c7c', 'color_gray' => 'stone']);
});

it('keeps the colour scheme in the admin and on the sign-in page', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('<style id="color-scheme">', false)
        ->assertSee('--color-accent:#8a1c7c', false);

    auth()->logout();

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<style id="color-scheme">', false);
});

it('leaves the colour scheme out of the public pages', function () {
    $entry = Entry::factory()->page()->published()->create(['title' => 'About', 'slug' => 'about', 'path' => 'about']);

    $this->get(route('home'))
        ->assertOk()
        ->assertDontSee('id="color-scheme"', false)
        ->assertDontSee('#8a1c7c', false);

    $this->get($entry->url())
        ->assertOk()
        ->assertSee('About')
        ->assertDontSee('id="color-scheme"', false)
        ->assertDontSee('#8a1c7c', false);
});
