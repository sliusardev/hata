<?php

use App\Models\User;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Slider;
use Hata\Forms\FormPlace;
use Hata\Pages\Page;
use Livewire\Livewire;

class SliderTestPage extends Page
{
    /** @var array<string, mixed>|null */
    public ?array $stored = null;

    public function key(): string
    {
        return 'slider-test';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [
            Section::make('Quality')->description('How images are compressed.')->schema([
                Slider::make('quality')->label('Quality')->range(50, 100)->rangeLabels('Smaller', 'Better')->required(),
            ]),
        ];
    }

    public function mount(): void
    {
        $this->form->fill(['quality' => 80]);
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

it('draws a range input with its value, the words at its ends, and the section description under its heading', function () {
    Livewire::test(SliderTestPage::class)
        ->assertSeeHtml('type="range"')
        ->assertSeeHtml('min="50"')
        ->assertSeeHtml('max="100"')
        ->assertSeeHtml('data-test="slider-value-quality">80<')
        ->assertSee('Smaller')
        ->assertSee('Better')
        ->assertSeeHtml('data-test="form-section-description"')
        ->assertSee('How images are compressed.');
});

it('stores an int within the range and refuses one outside it', function () {
    Livewire::test(SliderTestPage::class)
        ->set('data.quality', '65')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('stored', ['quality' => 65])
        ->set('data.quality', '101')
        ->call('save')
        ->assertHasErrors('data.quality');
});

it('stores a float for a fractional step, applies everywhere, and refuses a bad range or step', function () {
    expect(Slider::make('ratio')->range(0, 1)->step(0.1)->toStorage('0.3'))->toBe(0.3)
        ->and(Slider::make('ratio')->toStorage(''))->toBeNull();

    foreach ([FormPlace::Resource, FormPlace::Page, FormPlace::ContentType, FormPlace::ThemeSettings] as $place) {
        expect(Slider::make('q')->problemIn($place))->toBeNull();
    }

    expect(fn () => Slider::make('q')->range(5, 5))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Slider::make('q')->step(0))->toThrow(InvalidArgumentException::class);
});
