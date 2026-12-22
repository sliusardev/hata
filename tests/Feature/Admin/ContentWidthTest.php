<?php

use App\Models\User;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Content\Types\PostsType;
use Hata\Models\Entry;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Admin\ContentWidth;
use Hata\Support\Content\ContentTypes;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use Livewire\Livewire;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());
});

/**
 * Puts `$resource` in the registry under its key, in place of the fixture registered there (the routes stay).
 */
function swapWidthResource(Hata\Resources\Resource $resource): void
{
    (fn () => $this->resources[$resource->key()] = $resource)->call(app(Resources::class));
}

/**
 * The id of a saved machine, whose edit page has the side column (its Delete).
 */
function widthMachine(): int
{
    $machine = new Machine;
    $machine->forceFill(['name' => 'Lathe'])->save();

    return $machine->id;
}

/**
 * The machines resource with its own width and alignment.
 */
function machinesAt(?string $width, ?string $alignment = null): MachineResource
{
    return new class($width, $alignment) extends MachineResource
    {
        public function __construct(private readonly ?string $width, private readonly ?string $alignment) {}

        public function key(): string
        {
            return 'machines';
        }

        public function maxContentWidth(): ?string
        {
            return $this->width;
        }

        public function contentAlignment(): ?string
        {
            return $this->alignment;
        }
    };
}

/**
 * The page's central area (`<x-hata::admin.content>`): [its max-width class, its storage key, its starting state].
 *
 * @return array{string, string, string}
 */
function contentArea(string $html): array
{
    preg_match('/ data-content-width="([^"]*)" data-content-width-default="([^"]*)"/', $html, $match, PREG_OFFSET_CAPTURE);

    expect($match)->not->toBe([], 'The page has no <x-hata::admin.content>.');

    // The area's own tag, from its `<div` to its data attributes (an attribute before them may hold a `>`).
    $tag = substr($html, (int) strrpos(substr($html, 0, $match[0][1]), '<div '), $match[0][1]);
    preg_match('/\sclass="([^"]*)"/', $tag, $class);

    expect(explode(' ', $class[1] ?? ''))->toContain('w-full');

    preg_match('/\bmax-w-\S+/', $class[1] ?? '', $width);

    return [$width[0] ?? '', $match[1][0], $match[2][0]];
}

class WideReportsPage extends ReportsPage
{
    public function key(): string
    {
        return 'reports';
    }

    public function maxContentWidth(): ?string
    {
        return '4xl';
    }

    public function contentAlignment(): ?string
    {
        return 'center';
    }
}

describe('resolving', function () {
    test('with nothing set a page keeps its own width, aligned left, and a list starts full', function () {
        $form = ContentWidth::panel('users', '6xl');
        $list = ContentWidth::panel('users');

        expect([$form->size, $form->state, $form->classes()])->toBe(['6xl', 'left', 'w-full max-w-6xl'])
            ->and([$list->size, $list->state, $list->classes()])->toBe(['7xl', 'full', 'w-full max-w-7xl'])
            ->and($form->storageKey())->toBe('hata.content-width.users');
    });

    test('the panel config applies to every page, and full keeps the page\'s own width for left and center', function () {
        config(['hata.panel.max_content_width' => '5xl', 'hata.panel.content_alignment' => 'center']);

        expect(ContentWidth::panel('users', '3xl'))->size->toBe('5xl')->state->toBe('center')
            ->and(ContentWidth::panel('users'))->size->toBe('5xl')->state->toBe('center');

        config(['hata.panel.max_content_width' => 'full']);

        expect(ContentWidth::panel('users', '3xl'))->size->toBe('3xl')->state->toBe('full');
    });

    test('a declared width and alignment win over the panel\'s', function () {
        config(['hata.panel.max_content_width' => '5xl', 'hata.panel.content_alignment' => 'center']);

        expect(ContentWidth::resolve('pages.reports', 'screen-2xl', 'left'))->size->toBe('screen-2xl')->state->toBe('left')
            ->and(ContentWidth::resolve('pages.reports', '7xl', null))->size->toBe('7xl')->state->toBe('center')
            ->and(ContentWidth::resolve('pages.reports', null, 'left'))->size->toBe('5xl')->state->toBe('left');
    });

    test('every allowed width has its class written out', function (string $width) {
        expect(ContentWidth::resolve('x', $width, null)->classes())->toBe("w-full max-w-{$width}");
    })->with(['3xl', '4xl', '5xl', '6xl', '7xl', 'screen-2xl']);

    test('a width outside the list is refused, naming where it came from', function (mixed $width, string $message) {
        config(['hata.panel.max_content_width' => $width]);

        expect(fn () => ContentWidth::panel('users'))->toThrow(InvalidArgumentException::class, $message);
    })->with([
        'a size Hata does not offer' => ['8xl', "The config value hata.panel.max_content_width is [8xl]: use 'full' or one of '3xl', '4xl', '5xl', '6xl', '7xl', 'screen-2xl'."],
        'a class' => ['max-w-6xl', 'is [max-w-6xl]'],
        'Hata\'s own narrow width' => ['2xl', 'is [2xl]'],
        'a number' => [1200, 'is [1200]'],
    ]);

    test('an alignment other than left or center is refused', function () {
        config(['hata.panel.content_alignment' => 'right']);

        expect(fn () => ContentWidth::panel('users'))->toThrow(InvalidArgumentException::class, "The config value hata.panel.content_alignment is [right]: use 'left' or 'center'.");
    });

    test('a resource\'s wrong value names the resource', function () {
        expect(fn () => machinesAt('wide')->contentWidth())->toThrow(InvalidArgumentException::class, "The resource [machines] maxContentWidth() is [wide]: use 'full'")
            ->and(fn () => machinesAt(null, 'middle')->contentWidth())->toThrow(InvalidArgumentException::class, "The resource [machines] contentAlignment() is [middle]: use 'left' or 'center'.");
    });
});

describe('resource pages', function () {
    test('the list is full and the forms keep their widths by default, under the resource\'s key', function () {
        expect(contentArea(Livewire::test('hata::admin.resources.index', ['resource' => 'machines'])->html()))
            ->toBe(['max-w-7xl', 'hata.content-width.resources.machines', 'full'])
            // Delete is a header action: an edit form with nothing aside keeps the create form's width
            ->and(contentArea(Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => widthMachine()])->html()))
            ->toBe(['max-w-3xl', 'hata.content-width.resources.machines', 'left'])
            ->and(contentArea(Livewire::test('hata::admin.resources.create', ['resource' => 'machines'])->html()))
            ->toBe(['max-w-3xl', 'hata.content-width.resources.machines', 'left']);
    });

    test('the panel config applies to them', function () {
        config(['hata.panel.max_content_width' => '5xl', 'hata.panel.content_alignment' => 'center']);

        expect(contentArea(Livewire::test('hata::admin.resources.index', ['resource' => 'machines'])->html()))
            ->toBe(['max-w-5xl', 'hata.content-width.resources.machines', 'center'])
            ->and(contentArea(Livewire::test('hata::admin.resources.create', ['resource' => 'makers'])->html()))
            ->toBe(['max-w-5xl', 'hata.content-width.resources.makers', 'center']);
    });

    test('the resource\'s own width and alignment win over the panel\'s on its list and its forms', function () {
        config(['hata.panel.max_content_width' => '5xl', 'hata.panel.content_alignment' => 'center']);
        swapWidthResource(machinesAt('full', 'left'));

        expect(contentArea(Livewire::test('hata::admin.resources.index', ['resource' => 'machines'])->html()))
            ->toBe(['max-w-7xl', 'hata.content-width.resources.machines', 'full'])
            ->and(contentArea(Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => widthMachine()])->html()))
            ->toBe(['max-w-3xl', 'hata.content-width.resources.machines', 'full'])
            ->and(contentArea(Livewire::test('hata::admin.resources.create', ['resource' => 'machines'])->html()))
            ->toBe(['max-w-3xl', 'hata.content-width.resources.machines', 'full']);

        swapWidthResource(machinesAt('4xl', 'center'));

        expect(contentArea(Livewire::test('hata::admin.resources.create', ['resource' => 'machines'])->html()))
            ->toBe(['max-w-4xl', 'hata.content-width.resources.machines', 'center']);
    });

    test('the header carries the toggle, named by its state for a screen reader', function () {
        $html = Livewire::test('hata::admin.resources.index', ['resource' => 'machines'])
            ->assertSeeHtml('data-test="content-width-toggle"')
            ->assertSee(__('hata::common.content_width.center'))
            ->html();

        // One hidden name per state; resources/css/app.css shows only the current one, so it is the button's name.
        foreach (ContentWidth::STATES as $state) {
            expect($html)->toContain('<span class="sr-only" data-content-width-state="'.$state.'">'
                .e(__('hata::common.content_width.label', ['state' => __('hata::common.content_width.'.$state)])).'</span>');
        }
    });
});

describe('content type pages', function () {
    test('a type\'s list and form follow the panel, and the type\'s own values win', function () {
        config(['hata.panel.content_alignment' => 'center']);
        $page = Entry::factory()->page()->create();

        expect(contentArea(Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])->html()))
            ->toBe(['max-w-7xl', 'hata.content-width.content.pages', 'full'])
            ->and(contentArea(Livewire::test('hata::admin.resources.edit', ['resource' => 'pages', 'record' => $page->id])->html()))
            ->toBe(['max-w-7xl', 'hata.content-width.content.pages', 'center']);

        app(ContentTypes::class)->register(new class extends PostsType
        {
            public function maxContentWidth(): ?string
            {
                return 'screen-2xl';
            }

            public function contentAlignment(): ?string
            {
                return 'left';
            }
        });

        expect(contentArea(Livewire::test('hata::admin.resources.index', ['resource' => 'posts'])->html()))
            ->toBe(['max-w-screen-2xl', 'hata.content-width.content.posts', 'left'])
            ->and(contentArea(Livewire::test('hata::admin.resources.create', ['resource' => 'posts'])->html()))
            ->toBe(['max-w-screen-2xl', 'hata.content-width.content.posts', 'left'])
            ->and(Livewire::test('hata::admin.resources.create', ['resource' => 'posts'])->html())->toContain('data-test="content-width-toggle"');
    });
});

describe('block pages', function () {
    test('a block\'s form shares the Blocks list\'s section, and keeps its type\'s own width', function () {
        app(ContentTypes::class)->register(new TextBlock);
        $block = Entry::factory()->create(['type' => 'text']);

        expect(contentArea(Livewire::test('hata::admin.resources.create', ['resource' => 'text'])->html()))
            ->toBe(['max-w-7xl', 'hata.content-width.blocks', 'left'])
            ->and(contentArea(Livewire::test('hata::admin.resources.edit', ['resource' => 'text', 'record' => $block->id])->html()))
            ->toBe(['max-w-7xl', 'hata.content-width.blocks', 'left'])
            ->and(contentArea((string) $this->get(route('admin.blocks.all.index'))->getContent())[1])
            ->toBe('hata.content-width.blocks');

        $wide = new class extends TextBlock
        {
            public function maxContentWidth(): ?string
            {
                return '4xl';
            }
        };

        expect($wide->contentWidth('7xl'))->section->toBe('blocks')->size->toBe('4xl');
    });
});

describe('the area', function () {
    test('without a width or a section it is refused, naming what it needs', function () {
        try {
            Blade::render('<x-hata::admin.content>x</x-hata::admin.content>');
        } catch (ViewException $e) {
            $error = $e;

            while ($error instanceof ViewException && $error->getPrevious() !== null) {
                $error = $error->getPrevious();
            }
        }

        expect($error ?? null)->toBeInstanceOf(InvalidArgumentException::class)
            ->and($error->getMessage())->toStartWith('<x-hata::admin.content> needs a `width` (a resolved Hata\\Support\\Admin\\ContentWidth) or a `section`');
    });

    test('with a section alone it follows the panel', function () {
        expect(contentArea(Blade::render('<x-hata::admin.content section="reports" natural="5xl">x</x-hata::admin.content>')))
            ->toBe(['max-w-5xl', 'hata.content-width.reports', 'left']);
    });
});

describe('pages', function () {
    test('a page is full by default and its own values win over the panel\'s', function () {
        config(['hata.panel.max_content_width' => '5xl']);

        expect(contentArea(Livewire::test(ReportsPage::class)->html()))
            ->toBe(['max-w-5xl', 'hata.content-width.pages.reports', 'left'])
            ->and(contentArea(Livewire::test(WideReportsPage::class)->html()))
            ->toBe(['max-w-4xl', 'hata.content-width.pages.reports', 'center']);

        config(['hata.panel.max_content_width' => null]);

        expect(contentArea(Livewire::test(ReportsPage::class)->html())[2])->toBe('full');
    });
});

describe('Hata\'s own pages', function () {
    beforeEach(function () {
        app(ContentTypes::class)->register(new TextBlock); // the Blocks pages open with a block type
    });

    test('they keep their widths by default, carry the toggle and follow the panel config', function (string $url, string $section, string $classes, string $state) {
        $html = (string) $this->get($url)->assertOk()->getContent();

        expect(contentArea($html))->toBe([$classes, "hata.content-width.{$section}", $state])
            ->and(substr_count($html, 'data-test="content-width-toggle"'))->toBe(1);

        config(['hata.panel.max_content_width' => '7xl', 'hata.panel.content_alignment' => 'center']);

        expect(contentArea($this->get($url)->assertOk()->getContent()))->toBe(['max-w-7xl', "hata.content-width.{$section}", 'center']);
    })->with([
        'dashboard' => [fn () => route('admin.dashboard'), 'pages.dashboard', 'max-w-7xl', 'full'],
        'users' => [fn () => route('admin.users.index'), 'users', 'max-w-7xl', 'full'],
        'new user' => [fn () => route('admin.users.create'), 'users', 'max-w-3xl', 'left'],
        'roles' => [fn () => route('admin.roles.index'), 'roles', 'max-w-7xl', 'full'],
        'new role' => [fn () => route('admin.roles.create'), 'roles', 'max-w-3xl', 'left'],
        'site settings' => [fn () => route('admin.pages.site-settings'), 'pages.site-settings', 'max-w-3xl', 'left'],
        'media' => [fn () => route('admin.pages.media'), 'pages.media', 'max-w-7xl', 'full'],
        'optimizing media' => [fn () => route('admin.pages.media-optimize'), 'pages.media-optimize', 'max-w-3xl', 'left'],
        'features' => [fn () => route('admin.pages.features'), 'pages.features', 'max-w-3xl', 'left'],
        'themes' => [fn () => route('admin.pages.themes'), 'themes', 'max-w-7xl', 'left'],
        'maintenance actions' => [fn () => route('admin.pages.maintenance-actions'), 'pages.maintenance-actions', 'max-w-5xl', 'left'],
        'maintenance journal' => [fn () => route('admin.pages.maintenance-journal'), 'pages.maintenance-journal', 'max-w-5xl', 'left'],
        'maintenance logs' => [fn () => route('admin.pages.maintenance-logs'), 'pages.maintenance-logs', 'max-w-7xl', 'left'],
        'blocks' => [fn () => route('admin.blocks.all.index'), 'blocks', 'max-w-7xl', 'full'],
        'block positions' => [fn () => route('admin.pages.block-positions'), 'pages.block-positions', 'max-w-5xl', 'left'],
    ]);

    test('a Maintenance tab\'s cluster bar takes the page\'s width, alignment and storage key', function (string $route, string $classes) {
        foreach ([[null, null], ['7xl', 'center']] as [$width, $alignment]) {
            config(['hata.panel.max_content_width' => $width, 'hata.panel.content_alignment' => $alignment]);

            $html = (string) $this->get(route($route))->assertOk()->getContent();

            preg_match('/<div class="([^"]*) mb-6" data-content-width="([^"]*)" data-cluster-position="top">/', $html, $bar);
            [$pageClasses, $key, $state] = contentArea($html);

            expect($bar)->not->toBe([], 'The page has no cluster bar at the top.')
                ->and($bar[2])->toBe($key)->toBe('hata.content-width.pages.'.str_replace('admin.pages.', '', $route))
                ->and(explode(' ', $bar[1]))->toContain($pageClasses)
                ->and($pageClasses)->toBe($width === null ? $classes : 'max-w-7xl')
                ->and($state)->toBe($alignment ?? 'left');
        }
    })->with([
        'actions' => ['admin.pages.maintenance-actions', 'max-w-5xl'],
        'journal' => ['admin.pages.maintenance-journal', 'max-w-5xl'],
        'logs' => ['admin.pages.maintenance-logs', 'max-w-7xl'],
    ]);
});
