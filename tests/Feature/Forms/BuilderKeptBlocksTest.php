<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Content\LandingType;
use Tests\Fixtures\Resources\Machine;

/**
 * A page whose form is a builder of notices, kept in the session on save and filled from it.
 */
class KeptBlocksPage extends Page
{
    public function key(): string
    {
        return 'kept-blocks';
    }

    public function form(): array
    {
        return [Builder::make('sections')->blocks([Block::make('notice')->schema([TextInput::make('heading')])])];
    }

    public function mount(): void
    {
        $this->form->fill(session('kept-blocks', []));
    }

    public function save(): void
    {
        session(['kept-blocks' => $this->form->getState()]);
    }
}

/**
 * A stored block of a kind the code no longer declares.
 *
 * @return array<string, mixed>
 */
function keptPricing(): array
{
    return ['type' => 'pricing', 'data' => ['plans' => 3, 'currency' => 'UAH']];
}

beforeEach(function () {
    seedRolesAndPermissions();
    LandingType::$collapsed = true;
    app(ContentTypes::class)->register(new LandingType);
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    app(Resources::class)->register(new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'kept-machines';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                Builder::make('gallery')->blocks([Block::make('hero')->schema([TextInput::make('title')])]),
            ];
        }

        public function table(): array
        {
            return [];
        }
    });

    Hata::pages()->add(KeptBlocksPage::class);
    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

/**
 * The edit form of each place holding a known block and a stored unknown one, its builder's path, and a reader of
 * what that place stored after a save.
 *
 * @return array{0: Testable, 1: string, 2: Closure(): mixed}
 */
function keptBlocksPlace(string $place): array
{
    return match ($place) {
        'content type' => (function (): array {
            $entry = Entry::factory()->published()->create(['type' => 'landings', 'locale' => 'en', 'title' => 'Home', 'slug' => 'home', 'path' => 'home', 'fields' => ['content' => [
                ['type' => 'hero', 'data' => ['title' => 'Welcome']], keptPricing(),
            ]]]);

            return [Livewire::test('hata::admin.resources.edit', ['resource' => 'landings', 'record' => $entry->id]), 'fields.content', fn (): mixed => $entry->fresh()->fields['content']];
        })(),
        'resource' => (function (): array {
            $machine = new Machine;
            $machine->forceFill(['name' => 'Mower', 'gallery' => [['type' => 'hero', 'data' => ['title' => 'Welcome']], keptPricing()]])->save();

            return [Livewire::test('hata::admin.resources.edit', ['resource' => 'kept-machines', 'record' => $machine->id]), 'gallery', fn (): mixed => $machine->fresh()->gallery];
        })(),
        'page form' => (function (): array {
            session(['kept-blocks' => ['sections' => [['type' => 'notice', 'data' => ['heading' => 'Welcome']], keptPricing()]]]);

            return [Livewire::test(KeptBlocksPage::class), 'sections', fn (): mixed => session('kept-blocks')['sections']];
        })(),
    };
}

it('never stores a block of an unknown kind the browser made, nor its edit of a stored one', function (string $place) {
    [$form, $path, $stored] = keptBlocksPlace($place);

    $form->set("data.{$path}.1.data.plans", 999)
        ->set("data.{$path}.1.data.injected", '<script>x</script>')
        ->set("data.{$path}.2", ['_key' => 'forgedkey1', 'type' => 'promo', 'data' => ['html' => '<script>x</script>']])
        ->set("data.{$path}.3", ['type' => 'pricing', 'data' => ['plans' => 1]])
        ->call('save')
        ->assertHasNoErrors();

    expect($stored())->toHaveCount(2)
        ->and($stored()[0]['data'])->toHaveKey(in_array($place, ['content type', 'resource']) ? 'title' : 'heading')
        ->and(keysSorted($stored()[1]))->toBe(keysSorted(keptPricing()));
})->with(['content type', 'resource', 'page form']);

it('keeps a stored block of an unknown kind where the editor moves it, and drops it when removed', function (string $place) {
    [$form, $path, $stored] = keptBlocksPlace($place);

    $key = $form->get("data.{$path}.1._key");
    $form->rowAction('reorder', $path, 1, ['position' => 0])->call('save')->assertHasNoErrors();

    expect(keysSorted($stored()[0]))->toBe(keysSorted(keptPricing()))
        ->and($stored())->toHaveCount(2)
        // the form filled again after the save keeps the block's key, and the block is still a stored one
        ->and($form->get("data.{$path}.0._key"))->toBe($key)
        ->and(array_keys($form->get('keptRows')))->toBe([$key]);

    $form->rowAction('delete', $path, 0)->call('save')->assertHasNoErrors();

    expect($stored())->toHaveCount(1)
        ->and($stored()[0]['type'])->not->toBe('pricing');
})->with(['content type', 'resource', 'page form']);

it('keeps the folds and the stored blocks of an unknown kind when an action reads named fields again', function () {
    app(Resources::class)->register(new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'refreshed-machines';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                Builder::make('gallery')->collapsed()->blocks([Block::make('hero')->schema([TextInput::make('title')])]),
            ];
        }

        public function table(): array
        {
            return [];
        }

        public function getHeaderActions(string $page): array
        {
            return $page === 'edit' ? [
                Action::make('rename')
                    ->action(fn (Machine $record) => $record->forceFill(['name' => 'Renamed'])->save())
                    ->after(fn ($livewire) => $livewire->refreshFormData(['name'])),
            ] : [];
        }
    });
    $machine = new Machine;
    $machine->forceFill(['name' => 'Mower', 'gallery' => [['type' => 'hero', 'data' => ['title' => 'Welcome']], keptPricing()]])->save();

    $form = Livewire::test('hata::admin.resources.edit', ['resource' => 'refreshed-machines', 'record' => $machine->id]);
    $folded = $form->get('foldedRows');
    $kept = $form->get('keptRows');
    $keys = array_column($form->get('data.gallery'), '_key');

    $form->callAction('rename')
        ->assertSet('data.name', 'Renamed')
        ->assertSet('foldedRows', $folded)
        ->assertSet('keptRows', $kept);

    expect(array_column($form->get('data.gallery'), '_key'))->toBe($keys)
        ->and($folded)->not->toBe([])
        ->and($kept)->not->toBe([]);

    $form->call('save')->assertHasNoErrors();

    expect($machine->fresh()->gallery)->toHaveCount(2)
        ->and(keysSorted($machine->fresh()->gallery[1]))->toBe(keysSorted(keptPricing()));
});
