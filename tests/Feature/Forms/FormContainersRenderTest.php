<?php

use App\Models\User;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Hata;
use Hata\Resources\Resource;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;

/*
 * Pins how a resource form draws its containers (a section with columns(), tabs holding a section, an aside section,
 * loose fields between them): the hooks, the wire:keys, the frames and the wire:model paths. The form core walks every
 * container through one contract (`Hata\Forms\Components\Contracts\Container`); this markup is what it must keep.
 */

beforeEach(function () {
    seedRolesAndPermissions();

    Hata::resources()->register(new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'layout-desks';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                Section::make('Main')->description('About the machine')->columns(3)->schema([
                    TextInput::make('model')->columnSpan(2),
                    TextInput::make('power')->numeric()->columnSpan('full'),
                ]),
                Tabs::make()->tabs([
                    Tab::make('Details')->schema([
                        TextInput::make('body'),
                        Section::make('Inner')->schema([TextInput::make('search_index')]),
                    ]),
                    Tab::make('More')->schema([TextInput::make('photo_id')->numeric()]),
                ]),
                Section::make('Side')->schema([Toggle::make('featured')])->aside(),
            ];
        }

        public function table(): array
        {
            return [];
        }
    });

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'layout-desks.view', 'layout-desks.create'])->create());
});

/**
 * The opening tag of the element whose `data-test` is given.
 */
function containerTag(string $html, string $test): string
{
    preg_match('/<div\b[^>]*data-test="'.preg_quote($test, '/').'"[^>]*>/', $html, $match);

    return $match[0] ?? '';
}

it('draws the loose field, the section with columns, the tabs and the aside section with their hooks and keys', function () {
    // Blade's block markers say nothing about the markup
    $html = (string) preg_replace('/<!--\[if (?:END)?BLOCK\]><!\[endif\]-->/', '', Livewire::test('hata::admin.resources.create', ['resource' => 'layout-desks'])->assertOk()->html());
    $card = 'rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40';

    // every field once, at `data.<name>`
    foreach (['name', 'model', 'power', 'body', 'search_index', 'photo_id', 'featured'] as $name) {
        expect(substr_count($html, 'data-test="field-'.$name.'"'))->toBe(1)
            ->and($html)->toContain('wire:model="data.'.$name.'"');
    }

    // the main column in order: the loose card, the section, the tabs; the side column holds the aside section
    preg_match('/data-test="form-main".*?data-test="form-side"/s', $html, $main);
    preg_match('/data-test="form-side".*/s', $html, $side);

    expect($main[0] ?? '')->toMatch('/wire:key="form-main-group-0".*data-test="field-name".*wire:key="form-main-group-1"[^>]*data-test="form-section-main".*wire:key="form-main-tabs-2"[^>]*data-test="form-tabs-details"/s')
        ->and($side[0] ?? '')->toMatch('/wire:key="form-side-group-0"[^>]*data-test="form-section-side".*data-test="field-featured"/s')
        ->and($main[0] ?? '')->not->toContain('data-test="field-featured"');

    // the section card, its description, its grid and the spans
    expect(containerTag($html, 'form-section-main'))->toContain('class="'.$card.' p-5"')
        ->and($html)->toContain('data-test="form-section-description"')
        ->and($html)->toContain('<div class="grid gap-6 grid-cols-1 lg:grid-cols-3">')
        ->and($html)->toMatch('/<div\s+class="lg:col-span-2"\s+wire:key="field-model"\s+data-test="field-model"/')
        ->and($html)->toMatch('/<div\s+class="col-span-full"\s+wire:key="field-power"\s+data-test="field-power"/');

    // the tabs: a contained frame, a panel per tab keyed under the tabs, the inner section framed as in a tab
    expect(containerTag($html, 'form-tabs-details'))->toContain('wire:key="form-main-tabs-2"')
        ->and(containerTag($html, 'form-tabs-details'))->toContain('data-tabs-contained')
        ->and($html)->toContain('wire:key="form-main-tabs-2-panel-details"')
        ->and($html)->toContain('wire:key="form-main-tabs-2-panel-more"')
        ->and($html)->toMatch('/wire:key="form-main-tabs-2-details-group-0"\s*>\s*<div class="space-y-6">\s*<div\s+wire:key="field-body"/')
        ->and(containerTag($html, 'form-section-inner'))->toContain('class="rounded-lg border border-zinc-200 dark:border-zinc-700 p-5"')
        ->and(containerTag($html, 'form-section-inner'))->toContain('wire:key="form-main-tabs-2-details-group-1"')
        ->and($html)->toContain('wire:key="form-main-tabs-2-more-group-0"');

    // the loose card frames the field outside every container
    expect($html)->toMatch('/<div\s+class="'.preg_quote($card, '/').' p-5"\s+wire:key="form-main-group-0"/');
});
