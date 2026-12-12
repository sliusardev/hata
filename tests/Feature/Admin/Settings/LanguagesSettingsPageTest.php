<?php

use App\Models\User;
use Hata\Models\Setting;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Hata\Support\Toast;
use Livewire\Livewire;

beforeEach(fn () => seedRolesAndPermissions());

it('saves only the interface default and redirects back to its tab with a message', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    Livewire::test('hata::admin.settings.sections.languages')
        ->assertSet('values.default_locale', 'en')
        ->set('values.default_locale', 'uk')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.settings.edit', ['tab' => 'languages']));

    expect(Setting::query()->pluck('value', 'key')->sortKeys()->all())->toBe(['default_locale' => 'uk'])
        ->and(session(Toast::SESSION_KEY)['text'])->toBe(__('hata::site_settings.messages.saved'));
});

it('validates the interface default language', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    Livewire::test('hata::admin.settings.sections.languages')
        ->set('values.default_locale', 'fr')
        ->call('save')
        ->assertHasErrors(['values.default_locale']);

    expect(Setting::count())->toBe(0);
});

it('is forbidden without settings.edit, on mount and on every action', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $add = Livewire::test('hata::admin.settings.sections.languages');
    $confirm = Livewire::test('hata::admin.settings.sections.languages');

    $this->actingAs(User::factory()->withRole('editor')->create());

    $add->call('addLanguage', 'de')->assertForbidden();
    $confirm->call('confirmLanguage', 'remove', 'en')->assertForbidden();

    Livewire::test('hata::admin.settings.sections.languages')->assertForbidden();
});

describe('address prefixes', function () {
    beforeEach(function () {
        app(SiteSettings::class)->put([
            'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]],
            'content_default_locale' => 'uk',
        ]);
        $this->actingAs(User::factory()->withRole('admin')->create());
    });

    it('shows the switch for the default language\'s code and the two addresses it switches between', function () {
        Livewire::test('hata::admin.settings.sections.languages')
            ->assertSee(__('hata::site_settings.languages.prefix_default'))
            ->assertSeeHtml('data-test="prefix-default-switch"')
            ->assertSeeHtml('aria-checked="false"')
            ->assertSeeInOrder(['data-test="prefix-default-patterns"', '/about', '/uk/about'], false);
    });

    it('turns the switch on only after the confirmation, stores it and toasts', function () {
        $page = Livewire::test('hata::admin.settings.sections.languages')
            ->call('confirmPrefixDefault')
            ->assertSet('showPrefixDefaultModal', true)
            ->assertSee(__('hata::site_settings.languages.confirm.prefix_on.heading', ['language' => 'Ukrainian']))
            ->assertNoRedirect();

        expect(Setting::query()->where('key', 'content_prefix_default')->exists())->toBeFalse();

        $page->call('setPrefixDefault')->assertRedirect(route('admin.settings.edit', ['tab' => 'languages']));

        expect(Setting::query()->where('key', 'content_prefix_default')->value('value'))->toBeTrue()
            ->and(session(Toast::SESSION_KEY)['text'])->toBe(__('hata::site_settings.languages.messages.prefix_default_on', ['language' => 'Ukrainian', 'prefix' => 'uk']));
    });

    it('turns the switch off after the confirmation', function () {
        app(SiteSettings::class)->put(['content_prefix_default' => true]);

        Livewire::test('hata::admin.settings.sections.languages')
            ->assertSeeHtml('aria-checked="true"')
            ->call('confirmPrefixDefault')
            ->assertSee(__('hata::site_settings.languages.confirm.prefix_off.heading', ['language' => 'Ukrainian']))
            ->call('setPrefixDefault')
            ->assertRedirect(route('admin.settings.edit', ['tab' => 'languages']));

        expect(app(ContentLocales::class)->prefixesDefault())->toBeFalse();
    });

    it('offers "In addresses" only for a language with variants, the default one included', function () {
        Livewire::test('hata::admin.settings.sections.languages')
            ->assertSeeHtml('data-test="language-actions-uk"')
            ->assertSeeHtml('data-test="language-prefix-uk"')
            ->assertDontSeeHtml('data-test="language-prefix-en"')
            ->assertDontSeeHtml('wire:click="confirmLanguage(\'remove\', \'uk\')"');
    });

    it('gives the default language no menu when it has no variants', function () {
        app(SiteSettings::class)->put(['content_default_locale' => 'en']);

        Livewire::test('hata::admin.settings.sections.languages')
            ->assertDontSeeHtml('data-test="language-actions-en"')
            ->assertSeeHtml('data-test="language-actions-uk"');
    });

    it('stores a chosen prefix and prints it in the row\'s address', function () {
        app(SiteSettings::class)->put(['content_default_locale' => 'en']);

        Livewire::test('hata::admin.settings.sections.languages')
            ->call('editPrefix', 'uk')
            ->assertSet('showPrefixModal', true)
            ->assertSet('prefixChoice', 'uk')
            ->assertSee(__('hata::site_settings.languages.prefix.code_note', ['code' => 'uk']))
            ->set('prefixChoice', 'ua')
            ->call('savePrefix')
            ->assertRedirect(route('admin.settings.edit', ['tab' => 'languages']));

        expect(app(ContentLocales::class)->prefix('uk'))->toBe('ua')
            ->and(session(Toast::SESSION_KEY)['text'])->toBe(__('hata::site_settings.languages.messages.prefix_changed', ['language' => 'Ukrainian', 'prefix' => 'ua']));

        Livewire::test('hata::admin.settings.sections.languages')
            ->assertSeeInOrder(['data-test="site-language-uk"', '/ua/…'], false);
    });

    it('prints the default language\'s prefix in its row only while the switch is on', function () {
        app(SiteSettings::class)->put(['content_locales' => [['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true]]]);

        Livewire::test('hata::admin.settings.sections.languages')
            ->assertSeeHtml('data-test="language-address-uk">/</div>');

        app(SiteSettings::class)->put(['content_prefix_default' => true]);

        Livewire::test('hata::admin.settings.sections.languages')
            ->assertSeeHtml('data-test="language-address-uk">/ua/…</div>');
    });

    it('says that a language\'s addresses use another prefix than its code', function () {
        Livewire::test('hata::admin.settings.sections.languages')
            ->assertDontSeeHtml('data-test="prefix-replaced-note"')
            ->assertDontSeeHtml('data-test="language-code-note-uk"');

        app(SiteSettings::class)->put(['content_locales' => [['code' => 'uk', 'active' => true, 'prefix' => 'ua'], ['code' => 'en', 'active' => true]]]);

        Livewire::test('hata::admin.settings.sections.languages')
            ->assertSeeHtml('data-test="prefix-replaced-note"')
            ->assertSee(__('hata::site_settings.languages.prefix_replaced', ['code' => 'uk', 'prefix' => 'ua']))
            ->assertSeeHtml('data-test="language-code-note-uk"')
            ->assertDontSeeHtml('data-test="language-code-note-en"');
    });

    it('closes the dialog without storing, a toast or a reload when the prefix is not changed', function () {
        app(SiteSettings::class)->put(['content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true, 'prefix' => 'ua']]]);
        $stored = Setting::query()->orderBy('key')->get(['key', 'value', 'updated_at'])->toArray();
        $this->travel(5)->minutes();

        Livewire::test('hata::admin.settings.sections.languages')
            ->call('editPrefix', 'uk')
            ->assertSet('prefixChoice', 'ua')
            ->call('savePrefix')
            ->assertSet('showPrefixModal', false)
            ->assertNoRedirect()
            ->assertNotDispatched('toast-show');

        expect(Setting::query()->orderBy('key')->get(['key', 'value', 'updated_at'])->toArray())->toBe($stored)
            ->and(session(Toast::SESSION_KEY))->toBeNull();
    });

    it('refuses a prefix that is not a variant with a danger toast and stores nothing', function () {
        Livewire::test('hata::admin.settings.sections.languages')
            ->call('editPrefix', 'uk')
            ->set('prefixChoice', 'zz')
            ->call('savePrefix')
            ->assertNoRedirect()
            ->assertDispatched('toast-show', fn (string $name, array $params): bool => ($params['dataset']['variant'] ?? null) === 'danger');

        expect(app(ContentLocales::class)->prefix('uk'))->toBe('uk');
    });

    it('opens no dialog for a language without variants or not on the site', function () {
        Livewire::test('hata::admin.settings.sections.languages')
            ->call('editPrefix', 'en')
            ->assertSet('showPrefixModal', false)
            ->call('editPrefix', 'pl')
            ->assertSet('showPrefixModal', false)
            ->call('savePrefix')
            ->assertNoRedirect();
    });

    it('is forbidden without settings.edit', function () {
        $switch = Livewire::test('hata::admin.settings.sections.languages');
        $prefix = Livewire::test('hata::admin.settings.sections.languages')->call('editPrefix', 'uk')->set('prefixChoice', 'ua');
        $confirm = Livewire::test('hata::admin.settings.sections.languages');
        $edit = Livewire::test('hata::admin.settings.sections.languages');

        $this->actingAs(User::factory()->withRole('editor')->create());

        $confirm->call('confirmPrefixDefault')->assertForbidden();
        $switch->call('setPrefixDefault')->assertForbidden();
        $edit->call('editPrefix', 'uk')->assertForbidden();
        $prefix->call('savePrefix')->assertForbidden();

        expect(app(ContentLocales::class)->prefixesDefault())->toBeFalse()
            ->and(app(ContentLocales::class)->prefix('uk'))->toBe('uk');
    });
});
