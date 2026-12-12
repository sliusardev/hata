<?php

use App\Models\User;
use Hata\Forms\Components\Select;
use Hata\Forms\FormPlace;
use Hata\Pages\Page;
use Livewire\Attributes\Renderless;
use Livewire\Livewire;

class SelectServerSearchPage extends Page
{
    /** @var array<string, string> */
    public const CITIES = ['1' => 'Kyiv', '2' => 'Lviv', '3' => 'Odesa', '4' => 'Kharkiv'];

    public static string $filled = '';

    public static bool $hideCity = false;

    public static int $labelLookups = 0;

    /** @var array<string, mixed>|null */
    public ?array $stored = null;

    public function key(): string
    {
        return 'select-server-search';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [
            Select::make('city')
                ->getSearchResultsUsing(fn (string $search): array => array_filter(self::CITIES, fn (string $name): bool => $search === '' || str_contains(mb_strtolower($name), mb_strtolower($search))))
                ->getOptionLabelUsing(function (string $value): ?string {
                    self::$labelLookups++;

                    return self::CITIES[$value] ?? null;
                })
                ->hidden(self::$hideCity),
            Select::make('size')->options(['s' => 'Small', 'l' => 'Large']),
        ];
    }

    public function mount(): void
    {
        $this->form->fill(['city' => self::$filled, 'size' => '']);
    }

    public function save(): void
    {
        $this->stored = $this->form->getState();
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    SelectServerSearchPage::$filled = '';
    SelectServerSearchPage::$hideCity = false;
    SelectServerSearchPage::$labelLookups = 0;
});

it('answers the dropdown\'s search through one Livewire call, without a render', function () {
    $page = Livewire::test(SelectServerSearchPage::class);

    $page->call('searchFormSelect', 'city', 'iv');

    expect($page->instance()->searchFormSelect('city', '  iv '))->toBe([['value' => '1', 'label' => 'Kyiv'], ['value' => '2', 'label' => 'Lviv'], ['value' => '4', 'label' => 'Kharkiv']])
        ->and($page->instance()->searchFormSelect('city', ''))->toHaveCount(4)
        ->and((new ReflectionMethod(SelectServerSearchPage::class, 'searchFormSelect'))->getAttributes(Renderless::class))->toHaveCount(1);
});

it('answers nothing for a field that is no server-side select, or is hidden', function () {
    expect(Livewire::test(SelectServerSearchPage::class)->instance()->searchFormSelect('size', ''))->toBe([])
        ->and(Livewire::test(SelectServerSearchPage::class)->instance()->searchFormSelect('missing', ''))->toBe([]);

    SelectServerSearchPage::$hideCity = true;

    expect(Livewire::test(SelectServerSearchPage::class)->instance()->searchFormSelect('city', ''))->toBe([]);
});

it('keeps at most 50 results and cuts the typed text at 100 characters', function () {
    $seen = null;
    $select = Select::make('n')
        ->getSearchResultsUsing(function (string $search) use (&$seen): array {
            $seen = $search;

            return array_combine(range(1, 80), array_map(fn (int $i): string => "N{$i}", range(1, 80)));
        })
        ->getOptionLabelUsing(fn (): ?string => null);

    expect($select->getSearchResults(str_repeat('a', 150)))->toHaveCount(Select::SEARCH_RESULTS_LIMIT)
        ->and(Select::SEARCH_RESULTS_LIMIT)->toBe(50)
        ->and(mb_strlen((string) $seen))->toBe(100);
});

it('draws only the chosen value\'s option, labelled by one lookup', function () {
    SelectServerSearchPage::$filled = '2';

    $html = Livewire::test(SelectServerSearchPage::class)->html();

    expect($html)->toContain('value="2"')
        ->toContain('Lviv')
        ->not->toContain('Kyiv')
        ->toContain("search: 'city'")
        ->toContain('data-searchable="on"')
        ->and(SelectServerSearchPage::$labelLookups)->toBe(1);
});

it('accepts a value the label closure names and refuses one it does not', function () {
    Livewire::test(SelectServerSearchPage::class)
        ->set('data.city', '3')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('stored.city', '3')
        ->set('data.city', '9')
        ->call('save')
        ->assertHasErrors(['data.city'])
        ->set('data.city', '')
        ->call('save')
        ->assertHasNoErrors();
});

it('applies to a resource\'s and a page\'s form only, with a label closure, not translatable nor with disabled options', function () {
    $select = fn (): Select => Select::make('city')->getSearchResultsUsing(fn (): array => [])->getOptionLabelUsing(fn (): ?string => null);

    expect($select()->problemIn(FormPlace::Page))->toBeNull()
        ->and($select()->problemIn(FormPlace::Resource))->toBeNull()
        ->and($select()->problemIn(FormPlace::ContentType))->toContain('uses getSearchResultsUsing()')
        ->and($select()->problemIn(FormPlace::ThemeSettings))->toContain('uses getSearchResultsUsing()')
        ->and($select()->translatable()->problemIn(FormPlace::Page))->toContain('with translatable()')
        ->and($select()->disableOptionWhen(fn (): bool => false)->problemIn(FormPlace::Page))->toContain('with disableOptionWhen()')
        ->and(Select::make('city')->getSearchResultsUsing(fn (): array => [])->problemIn(FormPlace::Page))->toContain('without getOptionLabelUsing()')
        ->and(fn () => $select()->relationship('city'))->toThrow(LogicException::class, 'getSearchResultsUsing()');
});
