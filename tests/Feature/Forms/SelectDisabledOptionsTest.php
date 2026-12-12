<?php

use App\Models\User;
use Hata\Forms\Components\Radio;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Select;
use Hata\Forms\FormPlace;
use Hata\Pages\Page;
use Livewire\Livewire;

class SelectDisabledOptionsPage extends Page
{
    public static string $filled = '';

    /** @var array<string, mixed>|null */
    public ?array $stored = null;

    public function key(): string
    {
        return 'select-disabled-options';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [
            Select::make('plan')
                ->options(['free' => 'Free', 'pro' => 'Pro', 'gold' => 'Gold'])
                ->disableOptionWhen(fn (string $value): bool => $value !== 'free'),
        ];
    }

    public function mount(): void
    {
        $this->form->fill(['plan' => self::$filled]);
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

it('draws the disabled options disabled', function () {
    SelectDisabledOptionsPage::$filled = '';

    expect(Livewire::test(SelectDisabledOptionsPage::class)->html())
        ->toMatch('/<option\s+disabled="disabled"[^>]*value="pro"/')
        ->toMatch('/<option\s+disabled="disabled"[^>]*value="gold"/')
        ->not->toMatch('/<option\s+disabled="disabled"[^>]*value="free"/');
});

it('refuses a disabled option, unless it is the value the form was filled with', function () {
    SelectDisabledOptionsPage::$filled = 'gold';

    Livewire::test(SelectDisabledOptionsPage::class)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('stored', ['plan' => 'gold'])
        ->set('data.plan', 'pro')
        ->call('save')
        ->assertHasErrors(['data.plan'])
        ->set('data.plan', 'free')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('stored', ['plan' => 'free']);
});

it('applies to a resource\'s and a page\'s form, not with translatable() nor relationship()', function () {
    $select = Select::make('plan')->options(['a' => 'A'])->disableOptionWhen(fn (): bool => true);

    expect($select->problemIn(FormPlace::Page))->toBeNull()
        ->and($select->problemIn(FormPlace::Resource))->toBeNull()
        ->and($select->problemIn(FormPlace::ContentType))->toContain('uses disableOptionWhen()')
        ->and($select->problemIn(FormPlace::ThemeSettings))->toContain('uses disableOptionWhen()')
        ->and((clone $select)->translatable()->problemIn(FormPlace::Page))->toContain('with translatable()')
        ->and(fn () => $select->relationship('maker'))->toThrow(LogicException::class, 'disableOptionWhen()');
});

it('fills an integer key as its digits', function () {
    expect(Select::make('id')->toForm(5))->toBe('5')
        ->and(Select::make('id')->toForm(null))->toBe('');
});

it('refuses a disabled option with "This option is not available.", or the message given', function () {
    SelectDisabledOptionsPage::$filled = '';

    $form = Livewire::test(SelectDisabledOptionsPage::class)->set('data.plan', 'pro')->call('save');

    expect($form->errors()->first('data.plan'))->toBe(__('hata::forms.option_unavailable'))
        ->and(__('hata::forms.option_unavailable', [], 'en'))->toBe('This option is not available.');

    $rule = Select::make('plan')->options(['pro' => 'Pro'])->disableOptionWhen(fn (): bool => true, 'hata::site_settings.messages.role_unavailable')->disabledOptionRule('');
    $messages = [];
    $rule('data.plan', 'pro', function (string $message) use (&$messages) {
        $messages[] = $message;

        return new class
        {
            public function translate(): void {}
        };
    });

    expect($messages)->toBe(['hata::site_settings.messages.role_unavailable']);
});

it('refuses disabled options and the server-side search in a repeater row', function () {
    $options = ['a' => 'A', 'b' => 'B'];

    expect(fn () => Repeater::make('rows')->schema([Select::make('x')->options($options)->disableOptionWhen(fn (string $value): bool => $value === 'b')]))
        ->toThrow(InvalidArgumentException::class, 'disableOptionWhen()')
        ->and(fn () => Repeater::make('rows')->schema([Select::make('x')->getSearchResultsUsing(fn (): array => [])->getOptionLabelUsing(fn (): ?string => null)]))
        ->toThrow(InvalidArgumentException::class, 'getSearchResultsUsing()')
        ->and(fn () => Radio::make('x')->options($options)->relationship('maker'))->toThrow(LogicException::class, 'relationship()');
});
