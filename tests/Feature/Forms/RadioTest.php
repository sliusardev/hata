<?php

use App\Models\User;
use Hata\Forms\Components\Radio;
use Hata\Forms\Components\Select;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Pages\Page;
use Livewire\Livewire;

class RadioTestPage extends Page
{
    public static string $filled = '';

    /** @var array<string, mixed>|null */
    public ?array $stored = null;

    public function key(): string
    {
        return 'radio-test';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [
            Radio::make('plan')
                ->label('Plan')
                ->options(['free' => 'Free', 'pro' => 'Pro', 'gold' => 'Gold'])
                ->descriptions(['pro' => 'For teams'])
                ->disableOptionWhen(fn (string $value): bool => $value === 'gold')
                ->required(),
            Radio::make('tone')
                ->label('Tone')
                ->options(['warm' => 'Warm', 'cool' => 'Cool'])
                ->cards()
                ->columns(['default' => 2, 'sm' => 3])
                ->swatches(['warm' => ['#f97316', 'oklch(0.7 0.1 60)'], 'cool' => ['#0ea5e9']]),
            Radio::make('size')->label('Size')->options(['s' => 'S', 'm' => 'M'])->inline(),
        ];
    }

    public function mount(): void
    {
        $this->form->fill(['plan' => self::$filled, 'tone' => 'cool', 'size' => 's']);
    }

    public function save(): void
    {
        $this->stored = $this->form->getState();
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    RadioTestPage::$filled = 'free';
});

it('draws a radio group of native radios with descriptions, the disabled option disabled and the value checked', function () {
    $html = (string) preg_replace('/\s+/', ' ', Livewire::test(RadioTestPage::class)->html());

    expect($html)
        ->toContain('role="radiogroup" aria-labelledby="radio-data-plan-label"')
        ->toMatch('/<input type="radio" name="data.plan" value="free" wire:model="data.plan" checked/')
        ->toMatch('/<input type="radio" name="data.plan" value="gold" wire:model="data.plan"\s*disabled/')
        ->not->toMatch('/value="pro" wire:model="data.plan"\s*disabled/')
        ->toContain('For teams');
});

it('draws cards in their grid with the swatches, and an inline group in a row', function () {
    $html = (string) preg_replace('/\s+/', ' ', Livewire::test(RadioTestPage::class)->html());

    expect($html)
        ->toContain('grid gap-3 grid-cols-2 sm:grid-cols-3')
        ->toContain('style="background: #f97316"')
        ->toContain('style="background: oklch(0.7 0.1 60)"')
        ->toContain('flex flex-wrap gap-x-6 gap-y-3')
        ->toMatch('/<input type="radio" name="data.tone" value="cool" wire:model="data.tone" checked class="sr-only"/');
});

it('stores the chosen option and refuses a value that is not one, or a disabled one the form did not start with', function () {
    Livewire::test(RadioTestPage::class)
        ->set('data.plan', 'pro')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('stored', ['plan' => 'pro', 'tone' => 'cool', 'size' => 's'])
        ->set('data.plan', 'platinum')
        ->call('save')
        ->assertHasErrors('data.plan')
        ->set('data.plan', 'gold')
        ->call('save')
        ->assertHasErrors('data.plan');

    RadioTestPage::$filled = 'gold';

    Livewire::test(RadioTestPage::class)->call('save')->assertHasNoErrors()->assertSet('stored.plan', 'gold');
});

it('is a Select, so every reader of a select reads it', function () {
    expect(Radio::make('a'))->toBeInstanceOf(Select::class)
        ->and(Radio::make('a')->options(['x' => 'X'])->toStorage('x'))->toBe('x');
});

it('applies in a resource, a page, a content type, a theme\'s settings and a repeater\'s row', function () {
    $radio = fn (): Radio => Radio::make('preset')->options(['a' => 'A', 'b' => 'B'])->cards()->columns(2)->swatches(['a' => ['#000000']]);

    foreach ([FormPlace::Resource, FormPlace::Page, FormPlace::ContentType, FormPlace::ThemeSettings] as $place) {
        expect($radio()->problemIn($place))->toBeNull();
    }

    expect($radio()->problemInRow())->toBeNull()
        ->and(Form::make([$radio()], FormPlace::ThemeSettings, 'the theme [test]')->field('preset'))->toBeInstanceOf(Radio::class);
});

it('refuses a server-side search, a colour that is no colour and a bad grid', function () {
    expect(Radio::make('a')->options(['x' => 'X'])->getSearchResultsUsing(fn (): array => [])->getOptionLabelUsing(fn (): string => 'X')->problemIn(FormPlace::Page))
        ->toContain('uses getSearchResultsUsing()')
        ->and(fn () => Radio::make('a')->swatches(['x' => ['red; background: url(x)']]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Radio::make('a')->swatches(['x' => ['url(//example.com/x.png)']]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Radio::make('a')->columns(['huge' => 2]))->toThrow(InvalidArgumentException::class)
        ->and(Radio::make('a')->options(['x' => 'X'])->searchable()->problemIn(FormPlace::Page))->toContain('searchable()');
});
