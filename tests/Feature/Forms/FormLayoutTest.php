<?php

use App\Models\User;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\FormPlace;
use Hata\Livewire\Admin\Settings\MailSettingsPage;
use Hata\Pages\Page;
use Livewire\Livewire;

class FormLayoutPage extends Page
{
    public function key(): string
    {
        return 'form-layout';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [
            Section::make('Server')->columns(6)->schema([
                TextInput::make('host')->columnSpan(3),
                TextInput::make('port')->columnSpan(['md' => 2, 'xl' => 1]),
                TextInput::make('notes')->columnSpan('full'),
                TextInput::make('user'),
            ]),
            Section::make('Plain')->schema([
                TextInput::make('name'),
                Textarea::make('summary')->recommendedLength(160),
            ]),
        ];
    }

    public function mount(): void
    {
        $this->form->fill(['summary' => 'Привіт']);
    }

    public function save(): void {}
}

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit'])->create());
});

/**
 * The class attribute of the element whose `data-test` is given, or null when it has none.
 */
function layoutClassOf(string $html, string $test): ?string
{
    return preg_match('/<div\s+(?:class="([^"]*)"\s+)?wire:key="[^"]*"\s+data-test="'.preg_quote($test, '/').'"/', $html, $match) === 1 ? ($match[1] ?? '') : null;
}

it('lays a section with columns() out in a grid, one column on a phone, each field spanning its columnSpan()', function () {
    $html = Livewire::test(FormLayoutPage::class)->html();

    expect($html)->toContain('<div class="grid gap-6 grid-cols-1 lg:grid-cols-6">')
        ->and(layoutClassOf($html, 'field-host'))->toBe('lg:col-span-3')
        ->and(layoutClassOf($html, 'field-port'))->toBe('md:col-span-2 xl:col-span-1')
        ->and(layoutClassOf($html, 'field-notes'))->toBe('col-span-full')
        ->and(layoutClassOf($html, 'field-user'))->toBe('');
});

it('leaves a section without columns() stacked as before', function () {
    $html = Livewire::test(FormLayoutPage::class)->html();

    expect($html)->toMatch('/data-test="form-section-plain".*?<div class="space-y-6">(?:(?!<div).)*<div\s+wire:key="field-name"/s')
        ->and(layoutClassOf($html, 'field-name'))->toBe('')
        ->and(Section::make('A')->gridClasses())->toBe('space-y-6')
        ->and(Section::make('A')->columns(['default' => 2, 'md' => 4])->gridClasses())->toBe('grid gap-6 grid-cols-2 md:grid-cols-4');
});

it('refuses unknown breakpoints and counts outside 1 to 12', function () {
    expect(fn () => Section::make('A')->columns(13))->toThrow(InvalidArgumentException::class, "The section [A]'s columns() has [13] columns at lg")
        ->and(fn () => Section::make('A')->columns(['phone' => 2]))->toThrow(InvalidArgumentException::class, 'breakpoint [phone]')
        ->and(fn () => TextInput::make('a')->columnSpan(0))->toThrow(InvalidArgumentException::class, "columnSpan() has [0] columns at lg: use 1 to 12 or 'full'")
        ->and(fn () => TextInput::make('a')->columnSpan('half'))->toThrow(InvalidArgumentException::class, '[half]');
});

it('takes columnSpan() in a resource\'s and a page\'s form only', function () {
    $field = TextInput::make('a')->columnSpan(2);

    expect($field->problemIn(FormPlace::Page))->toBeNull()
        ->and($field->problemIn(FormPlace::Resource))->toBeNull()
        ->and($field->problemIn(FormPlace::ContentType))->toContain('uses columnSpan()')
        ->and($field->problemIn(FormPlace::ThemeSettings))->toContain('uses columnSpan()')
        ->and($field->problemInRow())->toContain('uses columnSpan()');
});

it('counts a textarea\'s characters against its recommended length in the browser', function () {
    $html = Livewire::test(FormLayoutPage::class)->html();

    expect($html)->toContain('data-test="recommended-length"')
        ->toContain('>6</span> / 160')
        ->toContain("\$wire.\$get('data.summary')")
        ->and(Textarea::make('a')->recommendedLength(0)->recommendedLength)->toBeNull();
});

it('lays the SMTP fields out as host, port and encryption in one row and the login below', function () {
    $html = Livewire::test(MailSettingsPage::class)->html();

    expect($html)->toContain('<div class="grid gap-6 grid-cols-1 lg:grid-cols-6">')
        ->and(layoutClassOf($html, 'field-mail_host'))->toBe('lg:col-span-3')
        ->and(layoutClassOf($html, 'field-mail_port'))->toBe('lg:col-span-1')
        ->and(layoutClassOf($html, 'field-mail_scheme'))->toBe('lg:col-span-2')
        ->and(layoutClassOf($html, 'field-mail_username'))->toBe('lg:col-span-3')
        ->and(layoutClassOf($html, 'field-mail_password'))->toBe('lg:col-span-3');
});
