<?php

use App\Models\User;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Pages\Page;
use Livewire\Livewire;

class CollapsibleCardsPage extends Page
{
    public function key(): string
    {
        return 'collapsible-cards';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [
            Section::make('Server')->collapsible()->schema([TextInput::make('host')->required()]),
            Section::make('Advanced')->collapsed()->persistCollapsed()->schema([TextInput::make('port')->required()]),
            Section::make('Plain')->schema([TextInput::make('name')]),
        ];
    }

    public function save(): void
    {
        $this->form->getState();
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

/**
 * The opening tag of the element whose `data-test` is given.
 */
function collapsibleTag(string $html, string $test): string
{
    preg_match('/<div\b(?:(?!>).)*data-test="'.preg_quote($test, '/').'"(?:(?!>).)*>/s', $html, $match);

    return $match[0] ?? '';
}

it('makes a collapsible section\'s heading a button that folds the card, open unless collapsed()', function () {
    $html = Livewire::test(CollapsibleCardsPage::class)->html();
    $server = collapsibleTag($html, 'form-section-server');
    $advanced = collapsibleTag($html, 'form-section-advanced');

    expect($server)->toContain('data-collapsible')
        ->toContain('data-collapsed="false"')
        ->not->toContain('data-collapse-key')
        ->and($advanced)->toContain('data-collapsed="true"')
        ->toContain('data-collapse-key="hata.collapsed.pages.collapsible-cards.section.Advanced"')
        // a plain section keeps its plain heading
        ->and(collapsibleTag($html, 'form-section-plain'))->not->toContain('data-collapsible')
        ->and($html)->toMatch('/data-test="form-section-server".*?<button[^>]*aria-expanded="true"[^>]*data-test="card-toggle"/s')
        ->toMatch('/data-test="form-section-advanced".*?aria-expanded="false".*?style="display: none"[^>]*data-test="card-body"/s')
        // the fields stay in the page while folded
        ->toContain('data-test="field-port"');
});

it('draws a folded card open while it holds a validation error', function () {
    $html = Livewire::test(CollapsibleCardsPage::class)->call('save')->assertHasErrors(['data.port'])->html();

    expect(collapsibleTag($html, 'form-section-advanced'))->toContain('data-collapsed="false"')
        ->toContain('-errored');
});

it('makes a section collapsible through collapsed() and persistCollapsed()', function () {
    expect(Section::make('A')->isCollapsible)->toBeFalse()
        ->and(Section::make('A')->collapsed()->isCollapsible)->toBeTrue()
        ->and(Section::make('A')->persistCollapsed()->isCollapsible)->toBeTrue()
        ->and(Section::make('hata_resources.machines.sections.main')->collapseKey())->toBe('section.hata_resources.machines.sections.main');
});

it('names the heading button Collapse or Expand, with the chevron at its end', function () {
    $html = Livewire::test(CollapsibleCardsPage::class)->html();

    expect($html)->toMatch('/data-test="form-section-server".*?<button[^>]*aria-label="Server: Collapse"[^>]*title="Collapse".*?data-test="card-chevron"/s')
        ->toMatch('/data-test="form-section-advanced".*?<button[^>]*aria-label="Advanced: Expand"[^>]*title="Expand"/s');
});
