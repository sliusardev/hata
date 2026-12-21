<?php

use Hata\Models\InboxForm;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\Themes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'hata.content.locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true], ['code' => 'de', 'active' => false]],
        'hata.content.default_locale' => 'en',
    ]);
    $this->form = InboxForm::factory()->create();
});

it('thanks, is not indexed and starts no session', function () {
    $this->get("/f/{$this->form->code}/thanks")->assertOk()
        ->assertSee(__('hata::inbox.thanks.title', locale: 'en'))
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertHeaderMissing('Set-Cookie');

    $this->get('/f/aaaaaaaa/thanks')->assertNotFound();
});

it('speaks the language of the page the form is on', function (array $headers, string $language) {
    $this->get("/f/{$this->form->code}/thanks", $headers)->assertOk()
        ->assertSee('<html lang="'.$language.'"', false)
        ->assertSee(__('hata::inbox.thanks.title', locale: $language));
})->with([
    'the prefix of a page of this site' => [['Referer' => 'http://localhost/uk/contacts', 'Accept-Language' => 'en'], 'uk'],
    'no prefix: the default language' => [['Referer' => 'http://localhost/contacts', 'Accept-Language' => 'uk'], 'en'],
    'a language that is off' => [['Referer' => 'http://localhost/de/contacts', 'Accept-Language' => 'uk'], 'en'],
    'another site: the browser\'s' => [['Referer' => 'https://example.com/en/contacts', 'Accept-Language' => 'uk-UA,uk;q=0.9,en;q=0.5'], 'uk'],
    'nothing to go by' => [['Accept-Language' => 'ja'], 'en'],
]);

it('is drawn by the theme when it has the view', function () {
    useThemesFolder(['thankful' => "<?php\n\nreturn ['name' => 'Thankful'];\n"]);
    File::ensureDirectoryExists(config('hata.themes.path').'/thankful/forms');
    File::put(config('hata.themes.path').'/thankful/forms/thanks.blade.php', '<p>THEME {{ $form->name }}</p>');
    app(SiteSettings::class)->put([Themes::SETTING => 'thankful']);

    $this->get("/f/{$this->form->code}/thanks")->assertOk()->assertSee('THEME '.$this->form->name)->assertHeader('X-Robots-Tag', 'noindex');
});
