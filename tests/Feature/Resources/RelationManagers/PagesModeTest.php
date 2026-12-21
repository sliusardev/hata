<?php

use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Resources\Concerns\Publishable;
use Hata\Resources\PublicAddress;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Resources\RelationManagers\RelationManagerMode;
use Hata\Resources\RelationManagers\RelationManagerRegistry;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormCard;
use Livewire\Livewire;
use Tests\Fixtures\Content\NavigationsBlockType;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\Part;
use Tests\Fixtures\Resources\PartResource;
use Tests\Fixtures\Resources\ProductCategoryResource;
use Tests\Fixtures\Resources\ProductResource;
use Tests\Fixtures\Resources\RelationManagers\DocumentsRelationManager;
use Tests\Fixtures\Resources\RelationManagers\MachinesRelationManager;
use Tests\Fixtures\Resources\RelationManagers\PartsRelationManager;

beforeEach(function () {
    seedRolesAndPermissions();
});

function pagesMaker(string $name = 'Bosch'): Maker
{
    $maker = new Maker;
    $maker->forceFill(['name' => $name])->save();

    return $maker;
}

function pagesUser(): void
{
    rmUser(['makers.view', 'makers.edit', 'machines.view', 'machines.create', 'machines.edit', 'machines.delete']);
}

function pagesReturn(Maker $maker): string
{
    return "/admin/resources/makers/{$maker->id}/edit?relation=machines";
}

/**
 * Machines (or makers) under `$key` listing the one manager.
 *
 * @param  class-string<RelationManager>  $manager
 */
function pagesOwner(string $class, string $key, string $manager): Resource
{
    return $class === MakerResource::class
        ? new class($key, $manager) extends MakerResource
        {
            public function __construct(private string $ownKey, private string $manager) {}

            public function key(): string
            {
                return $this->ownKey;
            }

            public function getRelations(): array
            {
                return [$this->manager];
            }
        }
    : new class($key, $manager) extends MachineResource
    {
        public function __construct(private string $ownKey, private string $manager) {}

        public function key(): string
        {
            return $this->ownKey;
        }

        public function getRelations(): array
        {
            return [$this->manager];
        }
    };
}

class PublishedPart extends Part
{
    use Publishable;
}

it('opens a plain related resource in the dialog, and its pages for each trigger', function (Closure $resource) {
    $related = $resource();

    expect(RelationManagerMode::decide(new PartResource, false))->toBe(RelationManagerMode::Modal)
        ->and(RelationManagerMode::decide($related, false))->toBe(RelationManagerMode::Pages)
        // its own form() always opens the dialog
        ->and(RelationManagerMode::decide($related, true))->toBe(RelationManagerMode::Modal)
        ->and(RelationManagerMode::decide(null, false))->toBe(RelationManagerMode::None);
})->with([
    'translatable' => fn () => new ProductCategoryResource,
    'publishes' => fn () => new class extends PartResource
    {
        public static string $model = PublishedPart::class;

        public function key(): string
        {
            return 'published-parts';
        }
    },
    'a public address' => fn () => new class extends PartResource
    {
        public function key(): string
        {
            return 'addressed-parts';
        }

        public function publicAddress(): ?PublicAddress
        {
            return PublicAddress::base('parts');
        }
    },
    'tabs' => fn () => new class extends PartResource
    {
        public function key(): string
        {
            return 'tabbed-parts';
        }

        public function form(): array
        {
            return [Tabs::make()->tabs([Tab::make('Main')->schema([TextInput::make('name')])])];
        }
    },
    'an aside field' => fn () => new class extends PartResource
    {
        public function key(): string
        {
            return 'aside-parts';
        }

        public function form(): array
        {
            return [TextInput::make('name'), TextInput::make('sku')->aside()];
        }
    },
    'an inModal section' => fn () => new class extends PartResource
    {
        public function key(): string
        {
            return 'dialog-parts';
        }

        public function form(): array
        {
            return [TextInput::make('name'), Section::make('Stock')->inModal()->schema([TextInput::make('sku')])];
        }
    },
    'a relationship repeater' => fn () => new MachineResource,
    'form cards' => function () {
        Hata::formCards('resources.carded-parts')->add(FormCard::info('stock', 'hata::partials.admin.relations.loading'));

        return new class extends PartResource
        {
            public function key(): string
            {
                return 'carded-parts';
            }
        };
    },
    'menu items (a content type)' => fn () => new NavigationsBlockType,
]);

it('refuses a forced dialog over translatable records, and forced pages without a related resource', function () {
    app(Resources::class)->register(new ProductResource);

    $modal = new class extends MachinesRelationManager
    {
        protected static string $relationship = 'products';

        protected static ?string $mode = 'modal';
    };

    $pages = new class extends DocumentsRelationManager
    {
        protected static ?string $mode = 'pages';
    };

    expect(fn () => app(RelationManagerRegistry::class)->for(new class($modal::class) extends ProductCategoryResource
    {
        public function __construct(private string $manager) {}

        public function key(): string
        {
            return 'forced-categories';
        }

        public function getRelations(): array
        {
            return [$this->manager];
        }
    }))->toThrow(ResourceRegistrationException::class, "its records are translatable: they are created and edited on their resource's pages");

    expect(fn () => app(RelationManagerRegistry::class)->for(new class($pages::class) extends MachineResource
    {
        public function __construct(private string $manager) {}

        public function key(): string
        {
            return 'forced-machines';
        }

        public function getRelations(): array
        {
            return [$this->manager];
        }
    }))->toThrow(ResourceRegistrationException::class, 'opens the related resource\'s pages ($mode = \'pages\'), but its related model has no resource');
});

it('refuses a forced dialog over what only the related resource\'s form page saves', function () {
    app(Resources::class)->register(new PartResource);
    Hata::formCards('resources.parts')->add(FormCard::info('stock', 'hata::partials.admin.relations.loading'));

    $parts = new class extends PartsRelationManager
    {
        protected static ?string $mode = 'modal';
    };
    $machines = new class extends MachinesRelationManager
    {
        protected static ?string $mode = 'modal';
    };

    expect(fn () => app(RelationManagerRegistry::class)->for(pagesOwner(MachineResource::class, 'carded-owner', $parts::class)))
        ->toThrow(ResourceRegistrationException::class, "forces the dialog (\$mode = 'modal'), but its form has form cards")
        ->and(fn () => app(RelationManagerRegistry::class)->for(pagesOwner(MakerResource::class, 'repeater-owner', $machines::class)))
        ->toThrow(ResourceRegistrationException::class, "forces the dialog (\$mode = 'modal'), but its form holds the field [specs]");
});

it('refuses a $mode that is neither modal nor pages', function (string $mode) {
    $manager = new class extends PartsRelationManager
    {
        protected static ?string $mode = null;

        public static function setMode(string $mode): void
        {
            self::$mode = $mode;
        }
    };
    $manager::setMode($mode);

    expect(fn () => app(RelationManagerRegistry::class)->for(pagesOwner(MachineResource::class, 'mode-owner-'.$mode, $manager::class)))
        ->toThrow(ResourceRegistrationException::class, "sets \$mode = '{$mode}': give 'modal' (its dialog) or 'pages'");
})->with(['none', 'modals']);

it('refuses an own form() holding a relationship repeater on the manager\'s first request, naming the field', function () {
    $manager = new class extends DocumentsRelationManager
    {
        public function form(): array
        {
            return [TextInput::make('title'), Repeater::make('specs')->relationship()->schema([TextInput::make('name')])];
        }
    };
    rmMachines([$manager::class]);
    rmUser(rmAll());

    // at mount, before Create is clicked
    expect(fn () => rmManager($manager::class, rmMachine()))
        ->toThrow('The field [specs] of the relation manager');
});

it('links create and edit to the related resource\'s pages with the way back', function () {
    pagesUser();
    $bosch = pagesMaker();
    $drill = new Machine;
    $drill->forceFill(['name' => 'Drill', 'maker_id' => $bosch->id])->save();

    $manager = Livewire::test(MachinesRelationManager::class, ['ownerResource' => 'makers', 'ownerKey' => $bosch->id]);
    $instance = $manager->instance();
    $return = urlencode(pagesReturn($bosch));

    expect($instance->mode())->toBe(RelationManagerMode::Pages)
        ->and($instance->headerActions()[0]->getUrl())->toBe(route('admin.resources.create', ['resource' => 'machines', 'return' => pagesReturn($bosch)]))
        ->and($manager->html())->toContain("machines/create?return={$return}")
        ->toContain("machines/{$drill->id}/edit?return={$return}")
        // the first column's link keeps the way back too
        ->and((fn () => $this->rowUrl())->call($instance)($drill))->toBe(route('admin.resources.edit', ['resource' => 'machines', 'record' => $drill->id, 'return' => pagesReturn($bosch)]));
});

it('ties a new record to the parent on the create page, hides its field and ignores a forged value', function () {
    pagesUser();
    $bosch = pagesMaker('Bosch');
    $makita = pagesMaker('Makita');

    Livewire::withQueryParams(['return' => pagesReturn($bosch)])
        ->test('hata::admin.resources.create', ['resource' => 'machines'])
        ->assertSet('returnTo', pagesReturn($bosch))
        ->assertSeeHtml('data-test="return-tie"')
        // the parent named with its model label, in the note and the back link: a title alone may read like a list
        ->assertSee('Adding to Maker “Bosch”: it is set for you.')
        ->assertSee('Maker: Bosch')
        ->assertDontSeeHtml('data-test="field-maker_id"')
        ->set('data.name', 'Drill')
        ->set('data.maker_id', (string) $makita->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.resources.edit', ['resource' => 'makers', 'record' => $bosch->id, 'relation' => 'machines']));

    expect(Machine::query()->where('name', 'Drill')->sole()->maker_id)->toBe($bosch->id);
});

it('searches the records to associate through the search index, without regard to case in Cyrillic', function () {
    $manager = new class extends MachinesRelationManager
    {
        public function getHeaderActions(): array
        {
            return ['associate' => true];
        }
    };
    app(Resources::class)->register(pagesOwner(MakerResource::class, 'search-makers', $manager::class));
    rmUser(['search-makers.view', 'search-makers.edit', 'machines.view', 'machines.edit']);
    $bosch = pagesMaker();
    foreach (['Дриль Бош', 'Пилка', 'Drill'] as $name) {
        $machine = new Machine;
        $machine->forceFill(['name' => $name])->fillSearchIndex([$name]);
        $machine->save();
    }

    $found = Livewire::test($manager::class, ['ownerResource' => 'search-makers', 'ownerKey' => $bosch->id])
        ->mountAction('associate', placement: 'header')
        ->instance();

    expect(array_values($found->linkableOptions('бош')))->toBe(['Дриль Бош'])
        ->and(array_values($found->linkableOptions('ДРИЛЬ')))->toBe(['Дриль Бош']);
});
