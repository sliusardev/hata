<?php

namespace Hata\Actions;

use Closure;
use Hata\Actions\Exceptions\Halt;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Field;
use Hata\Forms\Form;
use Hata\Forms\Get;
use Hata\Forms\Set;
use Hata\Notifications\Notification;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Evaluator;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Livewire\Component;
use ReflectionClass;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use WeakMap;
use WeakReference;

/**
 * An action: a button or a link with Filament's names, the one action of every placement (a page's header, a table's
 * rows, its selection bar and toolbar, a form, a field, a widget, a notification). It either opens an address
 * (`url()`) or runs (`action()`), after a confirmation, a form (`schema()`) or steps (`steps()`) in the component's one
 * modal when it has one; the component's runner (`Concerns\InteractsWithActions`) mounts it, checks it again on the
 * call, and runs it. A notification's action runs in the browser instead (open, close, mark as read or unread, fire an
 * event; `problemIn(ActionPlace::Notification)`).
 *
 * Closures get what they ask for by name, then by type (`Hata\Support\Evaluator`): `$record`, `$records` (a bulk
 * action's), `$data` (the form's validated values), `$arguments`, `$action`, `$livewire`, `$user`, `$context` (the
 * table's `ListContext`), `$model`; a `Model`, `Collection`, `HataUser`, `ListContext`, `Action` or Livewire
 * `Component` parameter by its type. An action's closure may return a text (a success toast, as Hata's lists always
 * took) or a redirect; it refuses by throwing `ProtectedActionException` (a danger toast) or a `ValidationException`
 * (on the form's fields, else a danger toast), stops with `$action->halt()` (the modal stays) or `$action->cancel()`.
 *
 * A custom action is a subclass with `getDefaultName()` and `setUp()`: `ChangeStatusAction::make()`. Names are
 * camelCase (`forceDelete`, `viewOnSite`): they travel in `wire:click`.
 *
 * Checks: an address given as a string is checked when it is set (`url()`, so also by `fromArray()`), and a closure's
 * when it is read; the event name when it is set (`dispatch()`); the icon, colour, size and view when a notification's
 * action is turned into an array. So an action that reaches the session, the browser or a stored row never carries a
 * script address (`javascript:`, `data:`), markup in its icon, or a value outside its list.
 *
 * @phpstan-consistent-constructor
 *
 * @implements Arrayable<string, mixed>
 */
class Action implements Arrayable
{
    use Concerns\CanBeAuthorized;
    use Concerns\CanBeSerialized;
    use Concerns\HasForm;
    use Concerns\HasLifecycle;
    use Concerns\HasLook;
    use Concerns\HasModal;
    use Concerns\HasResult;

    public const array COLORS = ['primary', 'success', 'warning', 'danger', 'info', 'gray'];

    public const array SIZES = ['xs', 'sm', 'md'];

    /**
     * What a notification's action is drawn as.
     */
    public const array VIEWS = ['link', 'button'];

    /**
     * The modal widths `modalWidth()` takes.
     */
    public const array MODAL_WIDTHS = ['sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', '6xl', '7xl'];

    /**
     * An action's name: it travels in `wire:click`.
     */
    public const string NAME_PATTERN = '/\A[a-z][a-zA-Z0-9]*\z/';

    /**
     * How it is drawn: `button`, `link`, `iconButton`, or null for its place's default (a link in a notification, the
     * "⋮" menu on a record, a button elsewhere).
     */
    protected ?string $view = null;

    protected string|Closure|null $url = null;

    protected bool $shouldOpenUrlInNewTab = false;

    protected ?Closure $actionCallback = null;

    protected ?Model $record = null;

    /**
     * @var Collection<int, Model>|null
     */
    protected ?Collection $records = null;

    /**
     * @var array<string, mixed>
     */
    protected array $data = [];

    /**
     * @var array<string, mixed>
     */
    protected array $arguments = [];

    protected ?Component $livewire = null;

    protected ?ListContext $context = null;

    /**
     * A field action's field and its form's state (`$component`, `$get`, `$set`, `$state` in its closures).
     *
     * @var array{component: Field, get: Get, set: Set}|null
     */
    private ?array $field = null;

    /**
     * The action itself, weakly: a copy reads here which action it was copied from (`__clone()`).
     *
     * @var WeakReference<self>|null
     */
    private ?WeakReference $itself = null;

    /**
     * What each closure an action holds is bound to (`boundTo()`), weakly both ways; false for none.
     *
     * @var WeakMap<Closure, WeakReference<object>|false>|null
     */
    private static ?WeakMap $boundTo = null;

    /**
     * Per action class, the properties that may hold a closure (`closureSlots()`).
     *
     * @var array<class-string<self>, list<string>>
     */
    private static array $closureSlots = [];

    public function __construct(protected string $name)
    {
        $this->itself = WeakReference::create($this);
    }

    /**
     * A new action named `$name`, or by the class's `getDefaultName()` (a custom action's), with its `setUp()` run.
     *
     * @throws InvalidArgumentException when it has no name
     */
    public static function make(?string $name = null): static
    {
        $name ??= static::getDefaultName() ?? throw new InvalidArgumentException('The action ['.static::class.'] needs a name: give one to make(), or let the class say it in getDefaultName().');

        $action = new static($name);
        $action->setUp();

        return $action;
    }

    /**
     * A custom action's name when `make()` is given none (Filament's).
     */
    public static function getDefaultName(): ?string
    {
        return null;
    }

    /**
     * A custom action's own configuration, run by `make()` (Filament's): `$this->icon(…)->action(…)`.
     */
    protected function setUp(): void {}

    public function action(?Closure $action): static
    {
        $this->actionCallback = $action;

        return $this;
    }

    /**
     * The address it links to. `$shouldOpenInNewTab` left out keeps an earlier `openUrlInNewTab()`, in either order.
     */
    public function url(string|Closure|null $url, ?bool $shouldOpenInNewTab = null): static
    {
        $this->url = is_string($url) ? self::safeUrl($url) : $url;
        $this->shouldOpenUrlInNewTab = $shouldOpenInNewTab ?? $this->shouldOpenUrlInNewTab;

        return $this;
    }

    public function openUrlInNewTab(bool $condition = true): static
    {
        $this->shouldOpenUrlInNewTab = $condition;

        return $this;
    }

    /**
     * @internal the runner and the tables: the row the action is drawn for or runs on
     */
    public function record(?Model $record): static
    {
        $this->record = $record;

        return $this;
    }

    /**
     * @internal the runner: a bulk action's selected records
     *
     * @param  Collection<int, Model>|null  $records
     */
    public function records(?Collection $records): static
    {
        $this->records = $records;

        return $this;
    }

    /**
     * @internal the runner
     */
    public function livewire(?Component $livewire): static
    {
        $this->livewire = $livewire;

        return $this;
    }

    /**
     * @internal the runner and the tables: the list the action is drawn in
     */
    public function listContext(?ListContext $context): static
    {
        $this->context = $context;

        return $this;
    }

    /**
     * @internal the runner: the field a field action belongs to, and its form's state
     */
    public function field(Field $component, Get $get, Set $set): static
    {
        $this->field = ['component' => $component, 'get' => $get, 'set' => $set];

        return $this;
    }

    /**
     * @internal the runner
     *
     * @param  array<string, mixed>  $arguments
     */
    public function arguments(array $arguments): static
    {
        $this->arguments = $arguments;

        return $this;
    }

    /**
     * Adds to the arguments (Filament's `mergeArguments()`). From `mountUsing()` they are kept with the open dialog, so
     * the submit is told what the dialog was opened with. They go through the browser: check them as what it sent.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function mergeArguments(array $arguments): static
    {
        $this->arguments = [...$this->arguments, ...$arguments];

        return $this;
    }

    /**
     * @internal the runner: the form's validated values
     *
     * @param  array<string, mixed>  $data
     */
    public function formData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Its address for the record it is drawn for, checked (`safeUrl()`), or null.
     */
    public function getUrl(): ?string
    {
        $url = $this->evaluate($this->url);

        return is_string($url) && $url !== '' ? self::safeUrl($url) : null;
    }

    public function hasUrl(): bool
    {
        return $this->url !== null;
    }

    public function shouldOpenUrlInNewTab(): bool
    {
        return $this->shouldOpenUrlInNewTab;
    }

    public function hasAction(): bool
    {
        return $this->actionCallback !== null;
    }

    public function getRecord(): ?Model
    {
        return $this->record;
    }

    /**
     * @return Collection<int, Model>|null
     */
    public function getRecords(): ?Collection
    {
        return $this->records;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * @return array<string, mixed>
     */
    public function getArguments(): array
    {
        return $this->arguments;
    }

    public function getLivewire(): ?Component
    {
        return $this->livewire;
    }

    public function getListContext(): ?ListContext
    {
        return $this->context;
    }

    /**
     * A value of the action's: a closure is called with what the action is given (by name, then by type), anything
     * else is as it is.
     *
     * @param  array<string, mixed>  $named  more values by name, before the action's own
     * @param  array<string, mixed>  $typed  more values by type
     */
    public function evaluate(mixed $value, array $named = [], array $typed = []): mixed
    {
        if (! $value instanceof Closure) {
            return $value;
        }

        $user = $this->user();
        $field = $this->field;

        if ($field !== null) {
            $named += ['component' => $field['component'], 'get' => $field['get'], 'set' => $field['set'], 'state' => ($field['get'])($field['component']->name)];
            $typed += [Field::class => $field['component'], Get::class => $field['get'], Set::class => $field['set']];
        }

        return Evaluator::evaluate($value, [
            ...$named,
            'record' => $this->record,
            'records' => $this->records,
            'data' => $this->data,
            'arguments' => $this->arguments,
            'action' => $this,
            'livewire' => $this->livewire,
            'user' => $user,
            'context' => $this->context,
            'model' => $this->record !== null ? $this->record::class : null,
        ], [
            ...$typed,
            Model::class => $this->record,
            Collection::class => $this->records,
            HataUser::class => $user,
            ListContext::class => $this->context,
            self::class => $this,
            Component::class => $this->livewire,
        ]);
    }

    /**
     * What is wrong with the action in this place, as the end of "The action [name] of [owner] …", or null when it
     * fits: its name (but a notification's), a bulk action outside the selection bar (and only one there), a
     * notification's action that does more than the browser can, one that both links and runs, or does neither and
     * shows nothing, an icon button without an icon, a form and steps at once.
     */
    public function problemIn(ActionPlace $place): ?string
    {
        $bulk = $this instanceof BulkAction;

        return match (true) {
            $place !== ActionPlace::Notification && preg_match(self::NAME_PATTERN, $this->name) !== 1 => 'has a name that is not camelCase letters and digits (it travels in wire:click): name it like forceDelete.',
            $place === ActionPlace::Bulk && ! $bulk => 'is not a BulkAction: the selection bar takes BulkAction::make().',
            $place !== ActionPlace::Bulk && $bulk => 'is a BulkAction: only a table\'s bulkActions() take one.',
            $place === ActionPlace::Notification && ($this->actionCallback !== null || $this->hasModal() || $this->hooks !== [] || $this->authorization !== null) => 'runs in the browser (a notification\'s): it may only url(), markAsRead(), markAsUnread(), close() and dispatch().',
            $place === ActionPlace::Notification && $this->view === 'iconButton' => 'is an iconButton(): a notification draws a link or a button.',
            $place !== ActionPlace::Notification && $this->url !== null && $this->actionCallback !== null => 'both links (url()) and runs (action()): give one of them.',
            $place !== ActionPlace::Notification && $this->url !== null && $this->hasModal() => 'links (url()) and has a modal: a link opens no modal.',
            $place !== ActionPlace::Notification && $this->url === null && $this->actionCallback === null && ! $this->hasModal() => 'neither links (url()) nor runs (action()) nor shows a modal.',
            $this->view === 'iconButton' && $this->icon === null => 'is an iconButton() without an icon().',
            is_string($this->color) && ! in_array($this->color, self::COLORS, true) => "has the colour [{$this->color}]: use one of ".implode(', ', self::COLORS).'.',
            $this->schema !== null && $this->steps !== [] => 'has both schema() and steps(): give one of them.',
            default => null,
        };
    }

    /**
     * Clones keep their own forms (a compiled list's actions are copies of the registries').
     *
     * A ready action's own closures (`setUp()`'s, bound to the action they were made on) would read that action's state
     * (its resource, its memo, its record) from the copy: each closure bound to the action copied is bound to the copy
     * instead, in a property or in an array of them, an array's arrays too (`$hooks`, by stage). Any other closure (a
     * site's, or one bound to another action) is left as it is. What a closure is bound to is read once per closure
     * (`boundTo()`), so a copy costs a look at the few properties that may hold one (`closureSlots()`), not a reflection per closure.
     */
    public function __clone()
    {
        $this->forms = [];
        $source = $this->itself?->get();
        $this->itself = WeakReference::create($this);

        if ($source === null) {
            return;
        }

        foreach (self::$closureSlots[static::class] ??= self::closureSlots(static::class) as $property) {
            $value = $this->{$property} ?? null;

            if ($value instanceof Closure) {
                if (self::boundTo($value) === $source) {
                    $this->{$property} = $this->rebound($value);
                }
            } elseif (is_array($value) && $value !== []) {
                $rebound = $this->reboundIn($value, $source, 1);

                if ($rebound !== null) {
                    $this->{$property} = $rebound;
                }
            }
        }
    }

    /**
     * The properties of an action class that may hold a closure: those whose type takes one, `$hooks`, and a subclass's
     * own arrays and untyped ones. Read once per class.
     *
     * @param  class-string<self>  $class
     * @return list<string>
     */
    private static function closureSlots(string $class): array
    {
        $slots = [];

        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            // a subclass's private property is its own to copy (`__clone()` here cannot reach it)
            if ($property->isStatic() || ($property->isPrivate() && $property->getDeclaringClass()->getName() !== self::class)) {
                continue;
            }

            $type = $property->getType();
            $types = $type === null ? ['mixed'] : array_map(
                static fn (ReflectionType $named): string => $named instanceof ReflectionNamedType ? $named->getName() : 'object',
                $type instanceof ReflectionUnionType ? $type->getTypes() : [$type],
            );
            $own = $property->getDeclaringClass()->getName() !== self::class && ! in_array($property->getName(), ['data', 'arguments', 'forms'], true);
            $takesClosure = array_intersect($types, ['Closure', 'mixed', 'callable', 'object']) !== [];

            if ($takesClosure || $property->getName() === 'hooks' || ($own && array_intersect($types, ['array', 'iterable']) !== [])) {
                $slots[] = $property->getName();
            }
        }

        return $slots;
    }

    /**
     * The array with the closures bound to `$source` bound to this copy, down to `$depth` arrays below; null when it
     * holds none.
     *
     * @param  array<array-key, mixed>  $items
     * @return array<array-key, mixed>|null
     */
    private function reboundIn(array $items, self $source, int $depth): ?array
    {
        $changed = false;

        foreach ($items as $key => $item) {
            if ($item instanceof Closure) {
                if (self::boundTo($item) === $source) {
                    $items[$key] = $this->rebound($item);
                    $changed = true;
                }
            } elseif ($depth > 0 && is_array($item) && $item !== []) {
                $rebound = $this->reboundIn($item, $source, $depth - 1);

                if ($rebound !== null) {
                    $items[$key] = $rebound;
                    $changed = true;
                }
            }
        }

        return $changed ? $items : null;
    }

    private function rebound(Closure $closure): Closure
    {
        // `bind()` keeps the closure's scope; the copy is remembered as what it is bound to
        $copy = Closure::bind($closure, $this) ?? $closure;
        self::$boundTo ??= new WeakMap;
        self::$boundTo[$copy] = WeakReference::create($this);

        return $copy;
    }

    /**
     * The object a closure is bound to, read once per closure (a reflection costs more than the rest of a copy).
     */
    private static function boundTo(Closure $closure): ?object
    {
        self::$boundTo ??= new WeakMap;

        if (! isset(self::$boundTo[$closure])) {
            $this_ = (new ReflectionFunction($closure))->getClosureThis();
            self::$boundTo[$closure] = $this_ === null ? false : WeakReference::create($this_);
        }

        $bound = self::$boundTo[$closure];

        return $bound === false ? null : $bound->get();
    }

    /**
     * The record's name in a description's `:title`: its `title` or `name`, else its key.
     */
    protected function recordTitle(): string
    {
        $record = $this->record;

        if ($record === null) {
            return '';
        }

        foreach (['title', 'name'] as $attribute) {
            $value = $record->getAttribute($attribute);

            if (is_scalar($value) && (string) $value !== '') {
                return (string) $value;
            }
        }

        return '#'.$record->getKey();
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function assertIn(?string $value, array $allowed, string $what): void
    {
        if ($value !== null && ! in_array($value, $allowed, true)) {
            throw new InvalidArgumentException("An action has the {$what} [{$value}]: use one of ".implode(', ', $allowed).'.');
        }
    }
}
