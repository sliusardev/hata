<?php

use App\Models\User;
use Hata\Actions\Media\DeleteMedia;
use Hata\Actions\Settings\SetLogo;
use Hata\Actions\Settings\SettingImage;
use Hata\Livewire\Admin\Settings\AppearanceSettingsPage;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Models\Setting;
use Hata\Notifications\Notification;
use Hata\Support\Settings\SiteLogo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    Storage::fake('local');
});

function appearancePageMedia(string $name = 'logo.webp', ?string $mime = null): Media
{
    $media = Media::factory()->image()->create(['name' => $name, ...($mime === null ? [] : ['mime' => $mime])]);
    Storage::disk($media->disk)->put($media->path, 'file');

    return $media;
}

function appearancePageAdmin(): User
{
    return User::factory()->withRole('admin')->create();
}

it('is the Appearance tab of the settings cluster', function () {
    $this->actingAs(appearancePageAdmin());

    expect(route('admin.pages.appearance-settings', absolute: false))->toBe('/admin/settings/appearance');

    $this->get('/admin/settings/appearance')->assertOk()
        ->assertSee(__('hata::site_settings.logo.heading'))
        ->assertSee(__('hata::site_settings.logo.description'))
        ->assertSee(__('hata::site_settings.colors.heading'))
        ->assertSee('href="'.route('admin.pages.media-settings').'"', false);
});

it('stores a logo picked in the slot only on Save, records its usage and reloads the page', function () {
    $this->actingAs(appearancePageAdmin());
    $media = appearancePageMedia();

    $page = Livewire::test(AppearanceSettingsPage::class)
        ->assertSet('data.logo_light', null)
        ->set('data.logo_light', $media->id)
        ->assertHasNoErrors()
        ->assertNoRedirect();

    expect(Setting::count())->toBe(0)->and(MediaUsage::count())->toBe(0);

    $page->call('save')->assertHasNoErrors()->assertRedirect(route('admin.pages.appearance-settings'));

    $setting = Setting::query()->where('key', 'logo_light')->firstOrFail();
    expect($setting->value)->toBe($media->id)
        ->and(config('hata.panel.logo.light'))->toBe($media->id)
        ->and(MediaUsage::query()->where('media_id', $media->id)->where('field', 'logo_light')->where('usable_id', $setting->id)->count())->toBe(1);

    Notification::assertNotified(__('hata::site_settings.messages.saved'));
});

it('opens with the stored logo, previews it, and removes it when the slot is cleared', function () {
    $this->actingAs(appearancePageAdmin());
    $media = appearancePageMedia();
    app(SetLogo::class)->handle(auth()->user(), 'dark', $media->id);

    Livewire::test(AppearanceSettingsPage::class)
        ->assertSet('data.logo_dark', $media->id)
        ->assertSet('data.logo_light', null)
        ->assertSeeHtml('data-test="logo-preview-dark"')
        ->set('data.logo_dark', null)
        ->call('save')
        ->assertRedirect(route('admin.pages.appearance-settings'));

    expect(Setting::count())->toBe(0)
        ->and(MediaUsage::count())->toBe(0)
        ->and(Media::find($media->id))->not->toBeNull();
});

it('refuses a GIF, a document, a missing id or a tampered value on the slot and stores nothing', function (string $case) {
    $this->actingAs(appearancePageAdmin());
    $id = match ($case) {
        'array' => [1, 2],
        'gif' => appearancePageMedia('spinner.gif', 'image/gif')->id,
        'document' => Media::factory()->document()->create()->id,
        'missing' => 987654,
    };

    Livewire::test(AppearanceSettingsPage::class)
        ->set('data.logo_light', $id)
        ->call('save')
        ->assertHasErrors('data.logo_light')
        ->assertNoRedirect();

    expect(Setting::count())->toBe(0)->and(MediaUsage::count())->toBe(0);
})->with(['gif', 'document', 'missing', 'array']);

it('leaves the stored logo in place when another is refused', function () {
    $this->actingAs(appearancePageAdmin());
    $media = appearancePageMedia();
    app(SetLogo::class)->handle(auth()->user(), 'light', $media->id);

    Livewire::test(AppearanceSettingsPage::class)
        ->set('data.logo_light', appearancePageMedia('spinner.gif', 'image/gif')->id)
        ->call('save')
        ->assertHasErrors('data.logo_light');

    expect(config('hata.panel.logo.light'))->toBe($media->id);
});

it('changes nothing when the picker echoes an empty slot or the logo already stored', function () {
    $this->actingAs(appearancePageAdmin());

    Livewire::test(AppearanceSettingsPage::class)->set('data.logo_light', '')->call('save')->assertHasNoErrors();
    expect(Setting::count())->toBe(0);

    $media = appearancePageMedia();
    app(SetLogo::class)->handle(auth()->user(), 'light', $media->id);
    $before = Setting::query()->where('key', 'logo_light')->value('updated_at');

    Livewire::test(AppearanceSettingsPage::class)->set('data.logo_light', (string) $media->id)->call('save')->assertHasNoErrors();

    expect(MediaUsage::count())->toBe(1)
        ->and(Setting::query()->where('key', 'logo_light')->value('updated_at'))->toEqual($before);
});

it('refuses a library file as a logo to settings.edit without media.view, which keeps the one in place', function () {
    $media = appearancePageMedia();
    $other = appearancePageMedia('other.png', 'image/png');
    app(SetLogo::class)->handle(appearancePageAdmin(), 'light', $media->id);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create());

    Livewire::test(AppearanceSettingsPage::class)
        ->assertSeeHtml('data-test="media-picker-needs-access"')
        ->assertDontSeeHtml('data-test="media-picker-open"')
        ->set('data.color_scheme', 'rose')
        ->set('data.logo_dark', $other->id)
        ->call('save')
        ->assertHasErrors('data.logo_dark');

    expect(Setting::query()->where('key', 'logo_dark')->exists())->toBeFalse()
        ->and(Setting::query()->where('key', 'color_scheme')->exists())->toBeFalse()
        ->and(config('hata.panel.logo.light'))->toBe($media->id);

    Livewire::test(AppearanceSettingsPage::class)->set('data.color_scheme', 'rose')->call('save')->assertHasNoErrors();

    expect(Setting::query()->where('key', 'color_scheme')->value('value'))->toBe('rose')
        ->and(config('hata.panel.logo.light'))->toBe($media->id);
});

it('shows a note with Remove in the slot of a logo whose file is gone, and Remove clears it at once', function () {
    $this->actingAs(appearancePageAdmin());
    $media = appearancePageMedia();
    app(SetLogo::class)->handle(auth()->user(), 'dark', $media->id);
    Storage::disk($media->disk)->delete($media->path);
    SiteLogo::flush();

    $page = Livewire::test(AppearanceSettingsPage::class)
        ->assertSee(__('hata::site_settings.logo.missing'))
        ->assertSeeHtml('data-test="logo-missing-dark"')
        ->assertDontSeeHtml('data-test="logo-missing-light"');

    $page->call('removeLogo', 'dark')->assertRedirect(route('admin.pages.appearance-settings'));

    expect(Setting::query()->where('key', 'logo_dark')->exists())->toBeFalse()
        ->and(MediaUsage::count())->toBe(0);

    Notification::assertNotified(__('hata::site_settings.logo.removed'));
    Storage::disk('local')->assertMissing($media->path);
});

it('removes a stored logo with removeLogo, keeping the file', function () {
    $this->actingAs(appearancePageAdmin());
    $media = appearancePageMedia();
    app(SetLogo::class)->handle(auth()->user(), 'light', $media->id);

    Livewire::test(AppearanceSettingsPage::class)->call('removeLogo', 'light')->assertRedirect(route('admin.pages.appearance-settings'));

    expect(SiteLogo::isCustom())->toBeFalse()
        ->and(MediaUsage::count())->toBe(0)
        ->and(Media::find($media->id))->not->toBeNull();
    Storage::disk('local')->assertExists($media->path);
});

it('is forbidden without settings.edit', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view'])->create());

    Livewire::test(AppearanceSettingsPage::class)->assertForbidden();
    $this->get(route('admin.pages.appearance-settings'))->assertForbidden();
});

it('saves a custom scheme with its company colour and gray, and every page applies it', function () {
    $this->actingAs(appearancePageAdmin());

    Livewire::test(AppearanceSettingsPage::class)
        ->set('data.color_scheme', 'custom')
        ->set('data.color_accent', '#8A1C7C')
        ->set('data.color_gray', 'stone')
        ->set('data.color_tint_sidebar', false)
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->pluck('value', 'key')->only(['color_scheme', 'color_accent', 'color_gray', 'color_tint_sidebar'])->sortKeys()->all())
        ->toBe(['color_accent' => '#8a1c7c', 'color_gray' => 'stone', 'color_scheme' => 'custom', 'color_tint_sidebar' => false]);

    $this->get(route('admin.dashboard'))->assertSee('<style id="color-scheme">:root{', false)->assertSee('--color-accent:#8a1c7c', false);
});

it('stores the company colour and the gray with a custom scheme even when they were left as they opened', function () {
    $this->actingAs(appearancePageAdmin());

    Livewire::test(AppearanceSettingsPage::class)->set('data.color_scheme', 'custom')->call('save')->assertHasNoErrors();

    expect(Setting::query()->pluck('key')->sort()->values()->all())->toBe(['color_accent', 'color_gray', 'color_scheme']);
});

it('needs a valid hex company colour for a custom scheme', function (string $color) {
    $this->actingAs(appearancePageAdmin());

    Livewire::test(AppearanceSettingsPage::class)
        ->set('data.color_scheme', 'custom')
        ->set('data.color_accent', $color)
        ->call('save')
        ->assertHasErrors('data.color_accent');

    expect(Setting::count())->toBe(0);
})->with(['', 'blue', '#12345', '#12345g']);

it('shows the company colour and the gray for the custom scheme only, and hides the tint for neutral, in the browser', function () {
    $this->actingAs(appearancePageAdmin());

    $shown = fn (string $field, string $condition): string => 'data-test="field-'.$field.'"  x-show="'.e('(($get) => '.$condition.')');

    Livewire::test(AppearanceSettingsPage::class)
        ->assertSeeHtml($shown('color_accent', "(\$get('color_scheme') === 'custom')"))
        ->assertSeeHtml($shown('color_gray', "(\$get('color_scheme') === 'custom')"))
        ->assertSeeHtml($shown('color_tint_sidebar', "!(\$get('color_scheme') === 'neutral')"));
});

it('previews the scheme in the form before it is saved, and answers the browser with its CSS', function () {
    $this->actingAs(appearancePageAdmin());

    $page = Livewire::test(AppearanceSettingsPage::class)
        ->assertSeeHtml('data-test="color-preview"')
        ->set('data.color_scheme', 'rose')
        ->assertSee('--color-accent:#e11d48', false);

    expect($page->call('previewCss')->effects['returns'][0] ?? null)->toContain('--color-accent:#e11d48')
        ->and(Setting::count())->toBe(0);
});

it('saves logos and colours all or nothing', function () {
    $this->actingAs(appearancePageAdmin());
    $media = appearancePageMedia();

    Livewire::test(AppearanceSettingsPage::class)
        ->set('data.logo_light', $media->id)
        ->set('data.color_scheme', 'custom')
        ->set('data.color_accent', 'nope')
        ->call('save')
        ->assertHasErrors('data.color_accent');

    expect(Setting::count())->toBe(0)->and(MediaUsage::count())->toBe(0);

    // A refused logo keeps the valid one and the colours out too.
    Livewire::test(AppearanceSettingsPage::class)
        ->set('data.logo_light', appearancePageMedia('light.png', 'image/png')->id)
        ->set('data.logo_dark', appearancePageMedia('spinner.gif', 'image/gif')->id)
        ->set('data.color_scheme', 'rose')
        ->call('save')
        ->assertHasErrors('data.logo_dark');

    expect(Setting::count())->toBe(0)
        ->and(MediaUsage::count())->toBe(0)
        ->and(config('hata.panel.logo.light'))->toBeNull()
        ->and(config('hata.panel.colors.scheme'))->not->toBe('rose');
});

it('rolls the colours and the first logo back when SetLogo refuses the second', function () {
    $this->actingAs(appearancePageAdmin());
    $light = appearancePageMedia('light.png', 'image/png');
    $dark = appearancePageMedia('dark.png', 'image/png');

    $this->mock(SetLogo::class, function ($mock) use ($light) {
        $mock->shouldReceive('handle')->andReturnUsing(function ($actor, string $variant, int $id) use ($light) {
            if ($id !== $light->id) {
                throw new AuthorizationException;
            }

            Setting::query()->create(['key' => 'logo_light', 'value' => $id]);
        });
    });

    Livewire::test(AppearanceSettingsPage::class)
        ->set('data.logo_light', $light->id)
        ->set('data.logo_dark', $dark->id)
        ->set('data.color_scheme', 'rose')
        ->call('save')
        ->assertHasErrors('data.logo_dark')
        ->assertNoRedirect();

    expect(Setting::count())->toBe(0);
});

it('saves a logo and colours together', function () {
    $this->actingAs(appearancePageAdmin());
    $media = appearancePageMedia();

    Livewire::test(AppearanceSettingsPage::class)
        ->set('data.logo_dark', $media->id)
        ->set('data.color_scheme', 'rose')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->where('key', 'logo_dark')->value('value'))->toBe($media->id)
        ->and(Setting::query()->where('key', 'color_scheme')->value('value'))->toBe('rose')
        ->and(MediaUsage::count())->toBe(1);
});

it('previews the logo in the slot before Save, and the stored one to a user without media.view', function () {
    $stored = appearancePageMedia('stored.webp');
    $picked = appearancePageMedia('picked.webp');
    app(SetLogo::class)->handle(appearancePageAdmin(), 'light', $stored->id);
    $preview = fn (Media $media): string => 'src="'.$media->url().'" alt="" class="h-12 w-auto max-w-full object-contain" data-test="logo-preview-light"';

    $this->actingAs(appearancePageAdmin());

    Livewire::test(AppearanceSettingsPage::class)
        ->assertSeeHtml($preview($stored))
        ->assertSeeHtml("\$wire.\$watch('data.logo_light', () => \$wire.\$refresh())")
        ->set('data.logo_light', $picked->id)
        ->assertSeeHtml($preview($picked))
        ->assertDontSeeHtml($preview($stored));

    Livewire::actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create())
        ->test(AppearanceSettingsPage::class)
        ->set('data.logo_light', $picked->id)
        ->assertSeeHtml($preview($stored))
        ->assertDontSeeHtml($preview($picked));
});

it('offers the schemes as cards with their colour dots, the saved one checked', function () {
    $this->actingAs(appearancePageAdmin());
    config(['hata.panel.colors.scheme' => 'rose']);

    $html = (string) preg_replace('/\s+/', ' ', Livewire::test(AppearanceSettingsPage::class)->html());

    expect($html)
        ->toContain('role="radiogroup" aria-label="'.__('hata::site_settings.colors.heading').'"')
        ->toContain('data-test="radio-option-color_scheme-custom"')
        ->toContain('style="background: #e11d48"')
        ->toMatch('/<input type="radio" name="data.color_scheme" value="rose" wire:model="data.color_scheme" checked class="sr-only"/')
        ->toContain(__('hata::site_settings.colors.schemes.custom'));
});

it('previews a crafted array value as an unset one, not as an error', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    $page = Livewire::test(AppearanceSettingsPage::class)->set('data.color_scheme', ['x']);

    expect($page->call('previewCss')->effects['returns'][0] ?? null)->toBeString();
});

it('stores the look of the sign-in pages: layout, picture with its usage, texts of the active languages', function () {
    $this->actingAs(appearancePageAdmin());
    $media = appearancePageMedia('office.webp');

    Livewire::test(AppearanceSettingsPage::class)
        ->assertSet('data.auth_layout', 'simple')
        ->set('data.auth_layout', 'split')
        ->set('data.auth_image', $media->id)
        ->set('data.auth_heading.en', ' Welcome ')
        ->call('save')->assertHasNoErrors();

    expect(config('hata.panel.auth.layout'))->toBe('split')
        ->and(config('hata.panel.auth.image'))->toBe($media->id)
        ->and(config('hata.panel.auth.heading'))->toBe(['en' => 'Welcome'])
        ->and(Setting::query()->where('key', 'auth_text')->exists())->toBeFalse();

    $usage = MediaUsage::query()->where('field', 'auth_image')->sole();
    expect($usage->label())->toBe(__('hata::site_settings.auth.usage'))
        ->and($usage->url(auth()->user()))->toBe(route('admin.pages.appearance-settings'));

    app()->forgetScopedInstances();
    Livewire::test(AppearanceSettingsPage::class)->assertSet('data.auth_image', $media->id)->set('data.auth_image', null)->call('save')->assertHasNoErrors();
    expect(config('hata.panel.auth.image'))->toBeNull()->and(MediaUsage::count())->toBe(0);
});

it('refuses an unknown layout, a long heading, an SVG picture and one the user may not browse', function () {
    $this->actingAs(appearancePageAdmin());
    $svg = appearancePageMedia('mark.svg', 'image/svg+xml');

    Livewire::test(AppearanceSettingsPage::class)->set('data.auth_layout', 'castle')->call('save')->assertHasErrors('data.auth_layout');
    Livewire::test(AppearanceSettingsPage::class)->set('data.auth_layout', 'split')->set('data.auth_heading.en', str_repeat('a', 81))->call('save')->assertHasErrors('data.auth_heading.en');
    Livewire::test(AppearanceSettingsPage::class)->set('data.auth_image', $svg->id)->call('save')->assertHasErrors('data.auth_image');

    $media = appearancePageMedia();
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create());
    Livewire::test(AppearanceSettingsPage::class)->set('data.auth_layout', 'card')->set('data.auth_image', $media->id)->call('save')->assertHasErrors('data.auth_image');

    expect(Setting::count())->toBe(0);
});

it('stops using the picture of the sign-in pages when its file is deleted', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $media = appearancePageMedia();
    app(SettingImage::class)->set(auth()->user(), 'auth_image', $media->id, ['webp'], 'Picture');

    app(DeleteMedia::class)->handle(auth()->user(), $media);

    expect(config('hata.panel.auth.image'))->toBeNull();
});
