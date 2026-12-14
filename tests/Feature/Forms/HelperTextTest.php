<?php

use App\Models\User;
use Hata\Content\ContentType;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\MenuItems;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Maker;

beforeEach(function () {
    seedRolesAndPermissions();
});

const HELPER_HINT = 'Written on the plate under the motor';

/**
 * The part of the page that is the field's own element (`data-test="field-<name>"`), up to the next field's (each
 * field's element is keyed and marked `field-<name>`; the elements inside a field, a link's, a row's or a media
 * picker's, are not both).
 */
function helperFieldHtml(string $html, string $name): string
{
    $start = strpos($html, 'data-test="field-'.$name.'"');
    expect($start)->not->toBeFalse();
    $next = preg_match('~wire:key="field-[^"]*" data-test="field-~', $html, $match, PREG_OFFSET_CAPTURE, $start + 1) === 1 ? $match[0][1] : false;

    return substr($html, $start, $next === false ? null : $next - $start);
}

/**
 * How often the hint is drawn as text (Flux also repeats a description in an attribute of the control).
 */
function helperShown(string $html): int
{
    return preg_match_all('~>\s*'.preg_quote(HELPER_HINT, '~').'\s*<~', $html);
}

/**
 * Checks the hint is drawn once, inside the field's element, and after its input when the input binds there.
 */
function assertHelperBelow(string $html, string $name): void
{
    $field = helperFieldHtml($html, $name);

    expect(helperShown($html))->toBe(1)
        ->and(helperShown($field))->toBe(1);

    $input = strpos($field, 'wire:model="data.'.$name.'"');

    if ($input !== false) {
        preg_match('~>\s*'.preg_quote(HELPER_HINT, '~').'~', $field, $match, PREG_OFFSET_CAPTURE);
        expect($match[0][1])->toBeGreaterThan($input);
    }
}

it('draws the helper text for every field kind of a resource form, below the input', function (Closure $field) {
    /** @var Field $declared */
    $declared = $field();
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public static ?Field $extra = null;

        public function key(): string
        {
            return 'hint-machines';
        }

        public function form(): array
        {
            return [TextInput::make('name'), self::$extra];
        }

        public function table(): array
        {
            return [];
        }
    };
    $resource::$extra = $declared->helperText(HELPER_HINT);
    app(Resources::class)->register($resource);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'hint-machines.create', 'hint-machines.view'])->create());

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'hint-machines'])->html();

    assertHelperBelow($html, $declared->name);
})->with([
    'text' => [fn () => TextInput::make('model')],
    'number' => [fn () => TextInput::make('power')->numeric()],
    'textarea' => [fn () => Textarea::make('body')],
    'select' => [fn () => Select::make('model')->options(['a' => 'A'])],
    'relationship select' => [fn () => Select::make('maker_id')->relationship('maker', 'name')],
    'toggle' => [fn () => Toggle::make('featured')],
    'date' => [fn () => DatePicker::make('released_on')],
    'color' => [fn () => ColorPicker::make('model')],
    'rich text' => [fn () => RichEditor::make('body')],
    'media file' => [fn () => MediaFile::make('photo_id')],
    'gallery' => [fn () => Gallery::make('gallery')],
    'repeater' => [fn () => Repeater::make('gallery')->schema([TextInput::make('title')])],
    'relationship repeater' => [fn () => Repeater::make('specs')->relationship()->schema([TextInput::make('name'), TextInput::make('value')])],
]);

it('draws the helper text of a link, a menu and a repeater in a content type\'s form, below its input', function (Closure $field, string $input) {
    /** @var Field $declared */
    $declared = $field();
    $type = new class extends ContentType
    {
        public static ?Field $extra = null;

        public function key(): string
        {
            return 'hint-notes';
        }

        public function modelLabel(): string
        {
            return 'Note';
        }

        public function navigationIcon(): string
        {
            return 'document';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'hint-notes';
        }

        public function fields(): array
        {
            return [self::$extra];
        }
    };
    $type::$extra = $declared->helperText(HELPER_HINT);
    app(ContentTypes::class)->register($type);
    app(SiteSettings::class)->put(['content_locales' => [['code' => 'en', 'active' => true]], 'content_default_locale' => 'en']);
    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());

    $html = Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'hint-notes'])->html();

    $field = helperFieldHtml($html, 'fields.'.$declared->name);
    preg_match('~>\s*'.preg_quote(HELPER_HINT, '~').'~', $field, $match, PREG_OFFSET_CAPTURE);

    expect(helperShown($html))->toBe(1)
        ->and(helperShown($field))->toBe(1)
        ->and(strpos($field, $input))->not->toBeFalse()
        ->and($match[0][1])->toBeGreaterThan(strpos($field, $input));
})->with([
    'link' => [fn () => Link::make('cta'), 'data-test="link-kind"'],
    'menu' => [fn () => MenuItems::make('menu'), 'data-test="menu-items-fields.menu"'],
    'repeater' => [fn () => Repeater::make('slides')->schema([TextInput::make('title')]), 'data-test="repeater-fields.slides"'],
]);

it('draws the relationship select\'s helper text below its search button when it searches', function () {
    // more makers than a select offers: the field searches them in a dialog
    $now = now();
    Maker::query()->insert(array_map(fn (int $i): array => ['name' => "Maker {$i}", 'created_at' => $now, 'updated_at' => $now], range(1, 201)));
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'hint-search-machines';
        }

        public function form(): array
        {
            return [TextInput::make('name'), Select::make('maker_id')->relationship('maker', 'name')->helperText(HELPER_HINT)];
        }

        public function table(): array
        {
            return [];
        }
    };
    app(Resources::class)->register($resource);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'hint-search-machines.create'])->create());

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'hint-search-machines'])->html();
    $field = helperFieldHtml($html, 'maker_id');

    expect(helperShown($field))->toBe(1)
        ->and(strpos($field, HELPER_HINT))->toBeGreaterThan(strpos($field, 'data-test="belongs-to-trigger"'));
});
