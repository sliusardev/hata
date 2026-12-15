<?php

use App\Models\User;
use Hata\Content\ContentType;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Forms\Schema;
use Hata\Pages\Page;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;

beforeEach(fn () => seedRolesAndPermissions());

class VisibleJsFormPage extends Page
{
    /** @var array<string, mixed>|null */
    public ?array $stored = null;

    public function key(): string
    {
        return 'visible-js-form';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [
            Select::make('method')->options(['server' => 'Server', 'smtp' => 'SMTP']),
            TextInput::make('host')->visibleJs(<<<'JS'
                $get('method') === 'smtp'
                JS)->rules(['required_if:data.method,smtp']),
            TextInput::make('note')->hiddenJs("\$get('method') === 'server'"),
            Section::make('SMTP')->visibleJs("\$get('method') === 'smtp'")->schema([
                TextInput::make('port')->integer(),
            ]),
        ];
    }

    public function save(): void
    {
        $this->stored = $this->form->getState();
    }
}

/**
 * The `x-show` expression drawn on the element whose `data-test` is given, decoded.
 */
function xShowOf(string $html, string $test): ?string
{
    if (preg_match('/data-test="'.preg_quote($test, '/').'"[^>]*?\sx-show="([^"]*)"/', $html, $match) !== 1) {
        return null;
    }

    return html_entity_decode($match[1], ENT_QUOTES);
}

it('draws the condition as x-show on the field and the section, with $get reading the form state', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $html = Livewire::test(VisibleJsFormPage::class)->html();

    expect(xShowOf($html, 'field-host'))->toBe("((\$get) => (\$get('method') === 'smtp'))((path) => String(path).split('.').reduce((value, key) => value?.[key], \$wire.data))")
        ->and(xShowOf($html, 'field-note'))->toStartWith("((\$get) => !(\$get('method') === 'server'))")
        ->and(xShowOf($html, 'form-section-smtp'))->toStartWith("((\$get) => (\$get('method') === 'smtp'))")
        ->and(xShowOf($html, 'field-method'))->toBeNull()
        ->and(xShowOf($html, 'field-port'))->toBeNull();
});

it('joins visibleJs() and hiddenJs() on one field', function () {
    $field = TextInput::make('a')->visibleJs("\$get('b')")->hiddenJs("\$get('c')");

    expect($field->xShow())->toStartWith("((\$get) => (\$get('b')) && !(\$get('c')))")
        ->and(TextInput::make('a')->visibleJs('  ')->xShow())->toBeNull()
        ->and(TextInput::make('a')->declaresJsVisibility())->toBeFalse();
});

it('keeps a hidden field in the form on the server: filled, validated and saved', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    Livewire::test(VisibleJsFormPage::class)
        ->assertSet('data.host', '')
        ->set('data.method', 'smtp')
        ->call('save')
        ->assertHasErrors(['data.host' => 'required_if'])
        ->set('data.host', 'smtp.example.com')
        ->set('data.port', '25')
        ->set('data.note', 'kept')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('stored', ['method' => 'smtp', 'host' => 'smtp.example.com', 'note' => 'kept', 'port' => 25]);
});

it('keeps the condition of a section narrowed to fewer fields', function () {
    $section = Section::make('SMTP')->visibleJs("\$get('m')")->schema([TextInput::make('a'), TextInput::make('b')]);
    $kept = Schema::narrow($section, fn ($field): bool => $field->name === 'a', fn () => null);

    expect($kept)->toBeInstanceOf(Section::class)
        ->and($kept)->not->toBe($section)
        ->and($kept->visibleJs)->toBe("\$get('m')")
        ->and(array_map(fn ($field) => $field->name, $kept->fields))->toBe(['a']);
});

it('applies to a resource\'s and a page\'s form only', function () {
    $field = TextInput::make('a')->visibleJs("\$get('b')");

    expect($field->problemIn(FormPlace::Resource))->toBeNull()
        ->and($field->problemIn(FormPlace::Page))->toBeNull()
        ->and($field->problemIn(FormPlace::ContentType))->toBe("uses visibleJs() or hiddenJs(): only a resource's or a page's field may (a content type draws every field). Remove them.")
        ->and(TextInput::make('a')->hiddenJs("\$get('b')")->problemIn(FormPlace::ThemeSettings))->toBe("uses visibleJs() or hiddenJs(): only a resource's or a page's field may (a theme setting draws every field). Remove them.")
        ->and(fn () => Repeater::make('rows')->schema([TextInput::make('a')->visibleJs("\$get('b')")]))->toThrow(InvalidArgumentException::class, 'visibleJs() or hiddenJs()');
});

it('is refused when a content type registers a field with it', function () {
    $type = new class extends ContentType
    {
        public function key(): string
        {
            return 'js-notes';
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
            return null;
        }

        public function fields(): array
        {
            return [TextInput::make('a')->visibleJs("\$get('b')")];
        }
    };

    expect(fn () => app(ContentTypes::class)->register($type))->toThrow(InvalidArgumentException::class, 'visibleJs() or hiddenJs()');
});

it('draws on a resource\'s form, in a tab too', function () {
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        public function key(): string
        {
            return 'js-machines';
        }

        public function form(): array
        {
            return [
                TextInput::make('name')->required(),
                Tabs::make('more')->tabs([
                    Tab::make('Details')->schema([TextInput::make('model')->visibleJs("\$get('name') !== ''")]),
                ]),
            ];
        }

        public function table(): array
        {
            return [];
        }
    };
    app(Resources::class)->register($resource);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'js-machines.create', 'js-machines.view', 'js-machines.edit'])->create());

    $html = Livewire::test('hata::admin.resources.create', ['resource' => 'js-machines'])->html();

    expect(xShowOf($html, 'field-model'))->toStartWith("((\$get) => (\$get('name') !== ''))");
});

it('cloaks a field and a section with a condition until Alpine decides, also after an update of another field', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $cloaked = fn (string $html, string $test): bool => preg_match('/data-test="'.preg_quote($test, '/').'"[^>]*?\sx-show="[^"]*"\s+x-cloak[\s>]/', $html) === 1;
    $page = Livewire::test(VisibleJsFormPage::class);

    // The browser keeps the shown state over a morph: Alpine drops x-cloak from the new markup as it clones the old state in.
    foreach ([$page->html(), $page->set('data.method', 'smtp')->set('data.note', 'x')->html()] as $html) {
        expect($cloaked($html, 'field-host'))->toBeTrue()
            ->and($cloaked($html, 'field-note'))->toBeTrue()
            ->and($cloaked($html, 'form-section-smtp'))->toBeTrue()
            ->and(preg_match('/data-test="field-method"[^>]*x-cloak/', $html))->toBe(0);
    }
});

it('refuses visibleJs() and columns() on a section of a theme settings form, and a content type form allows them', function () {
    $place = FormPlace::ThemeSettings;

    expect(fn () => Form::make([Section::make('x')->visibleJs('true')->schema([TextInput::make('a')])], $place))
        ->toThrow(InvalidArgumentException::class, 'visibleJs(), hiddenJs() or columns()')
        ->and(fn () => Form::make([Section::make('x')->columns(2)->schema([TextInput::make('a')])], $place))
        ->toThrow(InvalidArgumentException::class, 'visibleJs(), hiddenJs() or columns()')
        ->and(Form::make([Section::make('x')->visibleJs('true')->columns(2)->schema([TextInput::make('a')])], FormPlace::ContentType)->fields())
        ->toHaveCount(1);
});
