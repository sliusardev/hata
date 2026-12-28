<?php

use App\Models\User;
use Hata\Forms\Components\Hidden;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Pages\Page;
use Livewire\Livewire;

class HiddenTestPage extends Page
{
    /** @var array<string, mixed>|null */
    public ?array $stored = null;

    public function key(): string
    {
        return 'hidden-test';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [
            Hidden::make('loose'),
            Section::make('Rows')->schema([
                Hidden::make('source'),
                Repeater::make('rows')->itemLabel(fn (?array $state): string => 'About '.($state['key'] ?? ''))
                    ->schema([Hidden::make('key')->rules(['in:a,b']), TextInput::make('title')]),
            ]),
        ];
    }

    public function mount(): void
    {
        $this->form->fill(['loose' => 'one', 'source' => 5, 'rows' => [['key' => 'a', 'title' => 'First'], ['key' => 'b', 'title' => null]]]);
    }

    public function save(): void
    {
        $this->stored = $this->form->getState();
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

it('keeps a value without drawing it, in a form and in a row, whose header may tell it', function () {
    Livewire::test(HiddenTestPage::class)
        ->assertSee('About a')
        ->assertSeeHtml('field-rows-0-title')
        ->assertDontSeeHtml('field-rows-0-key')
        ->assertDontSeeHtml('field-loose')
        ->assertDontSeeHtml('field-source')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('stored', ['loose' => 'one', 'source' => 5, 'rows' => [['key' => 'a', 'title' => 'First'], ['key' => 'b', 'title' => null]]]);
});

it('is checked as any field, for the browser can change it', function () {
    Livewire::test(HiddenTestPage::class)->set('data.rows.0.key', 'c')->call('save')->assertHasErrors('data.rows.0.key');
    Livewire::test(HiddenTestPage::class)->set('data.loose', ['x'])->call('save')->assertHasErrors('data.loose');
});
