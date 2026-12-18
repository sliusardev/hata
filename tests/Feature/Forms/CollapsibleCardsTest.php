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
        ->toContain('data-collapse-key="hata.collapsed.pages.collapsible-cards.section.Advanced@form-main-1"')
        // a plain section keeps its plain heading
        ->and(collapsibleTag($html, 'form-section-plain'))->not->toContain('data-collapsible')
        ->and($html)->toMatch('/data-test="form-section-server".*?<button[^>]*aria-expanded="true"[^>]*data-test="card-toggle"/s')
        ->toMatch('/data-test="form-section-advanced".*?aria-expanded="false".*?style="display: none"[^>]*data-test="card-body"/s')
        // the fields stay in the page while folded
        ->toContain('data-test="field-port"');
});

it('draws a folded card open while it holds a validation error', function () {
    $html = Livewire::test(CollapsibleCardsPage::class)->call('save')->assertHasErrors(['data.port'])->html();

    // drawn open, with its wire:key kept and a marker keyed by its errors that opens it in the browser
    expect(collapsibleTag($html, 'form-section-advanced'))->toContain('data-collapsed="false"')
        ->toContain('wire:key="form-main-group-1"')
        ->toContain('data-errored')
        ->and($html)->toMatch('/<span hidden wire:key="card-[0-9a-f]+-errors-1-[0-9a-f]{32}" x-init="open = true"><\/span>/');
});

it('keys the error marker by the failed save, so the same error saved again opens a card folded over it', function () {
    $marker = function (string $html): string {
        preg_match('/<span hidden wire:key="(card-[0-9a-f]+-errors-[^"]+)" x-init="open = true">/', $html, $match);

        return $match[1] ?? '';
    };
    $page = Livewire::test(CollapsibleCardsPage::class)->call('save')->assertHasErrors(['data.port']);
    $first = $marker($page->html());

    // a request that fails no validation keeps the marker
    $page->set('data.host', 'example.org');
    $kept = $marker($page->html());

    $second = $marker($page->call('save')->assertHasErrors(['data.port'])->html());

    expect($first)->not->toBe('')
        ->and($kept)->toBe($first)
        ->and($second)->not->toBe('')
        ->not->toBe($first);
});

it('makes a section collapsible through collapsed() and persistCollapsed()', function () {
    expect(Section::make('A')->isCollapsible)->toBeFalse()
        ->and(Section::make('A')->collapsed()->isCollapsible)->toBeTrue()
        ->and(Section::make('A')->persistCollapsed()->isCollapsible)->toBeTrue()
        ->and(Section::make('hata_resources.machines.sections.main')->collapseKey())->toBe('section.hata_resources.machines.sections.main')
        ->and(Section::make('Main')->collapseKey('form-side-0'))->toBe('section.Main@form-side-0');
});

it('puts the button inside the heading, saying Collapse or Expand, with the chevron at its end', function () {
    $html = Livewire::test(CollapsibleCardsPage::class)->html();

    // the heading holds the button (the accordion pattern); its state is screen-reader text, not a label over it
    expect($html)->toMatch('/data-test="form-section-server".*?<h2[^>]*>\s*<button[^>]*title="Collapse"[^>]*data-test="card-toggle".*?<span class="sr-only"[^>]*>Collapse<\/span>.*?data-test="card-chevron"/s')
        ->toMatch('/data-test="form-section-advanced".*?<button[^>]*title="Expand".*?<span class="sr-only"[^>]*>Expand<\/span>/s')
        ->not->toContain('aria-label="Server');
});
