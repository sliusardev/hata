<?php

use App\Models\User;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Pages\Page;
use Illuminate\Support\Facades\Lang;
use Livewire\Livewire;

/**
 * A page whose form is a builder of a notice and a list of steps, kept in the session on save and filled from it.
 */
class BuilderInPagePage extends Page
{
    public function key(): string
    {
        return 'announcements';
    }

    public function form(): array
    {
        return [
            Builder::make('sections')->blocks([
                Block::make('notice')->icon('megaphone')->schema([TextInput::make('heading')->required(), RichEditor::make('body')]),
                Block::make('steps')->schema([Repeater::make('items')->schema([TextInput::make('step')])]),
            ])->addActionLabel('Add a section'),
        ];
    }

    public function mount(): void
    {
        $stored = session('announcements');

        if (is_array($stored)) {
            $this->form->fill($stored);
        }
    }

    public function save(): void
    {
        session(['announcements' => $this->form->getState()]);
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    Hata::pages()->add(BuilderInPagePage::class);

    Lang::addLines([
        'hata_pages.announcements.fields.sections.blocks.notice.label' => 'Notice',
        'hata_pages.announcements.fields.sections.blocks.notice.fields.heading' => 'Headline',
        'hata_pages.announcements.fields.sections.blocks.steps.fields.items.fields.step' => 'What to do',
    ], 'en');

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'announcements.view'])->create());
});

it('saves the blocks of a page form and fills them again', function () {
    Livewire::test(BuilderInPagePage::class)
        ->assertSeeText('Add a section')
        ->rowAction('add', 'sections', null, ['type' => 'notice'])
        ->rowAction('add', 'sections', null, ['type' => 'steps'])
        ->rowAction('add', 'sections.1.items')
        ->assertSeeText('Notice')
        ->assertSeeText('Headline')
        ->assertSeeText('What to do')
        ->set('data.sections.0.data.heading', 'Closed on Monday')
        ->set('data.sections.0.data.body', '<p>See <strong>you</strong></p>')
        ->set('data.sections.1.data.items.0.step', 'Call us')
        ->call('save')
        ->assertHasNoErrors();

    $blocks = [
        ['type' => 'notice', 'data' => ['heading' => 'Closed on Monday', 'body' => '<p>See <strong>you</strong></p>']],
        ['type' => 'steps', 'data' => ['items' => [['step' => 'Call us']]]],
    ];

    expect(session('announcements'))->toBe(['sections' => $blocks]);

    $page = Livewire::test(BuilderInPagePage::class)->assertSeeText('Notice · Closed on Monday');

    expect(array_column($page->get('data.sections'), 'type'))->toBe(['notice', 'steps'])
        ->and($page->get('data.sections.1.data.items.0.step'))->toBe('Call us');

    $page->set('data.sections.0.data.heading', '')->call('save')->assertHasErrors('data.sections.0.data.heading');

    expect($page->errors()->first('data.sections.0.data.heading'))->toContain('Headline');
});
