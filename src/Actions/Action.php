<?php

namespace Hata\Actions;

use Closure;
use Hata\Actions\Exceptions\Halt;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Step;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Notifications\Notification;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Evaluator;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Component;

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

    protected string|Closure|null $label = null;

    /**
     * The translation keys tried, in order, for an action without `label()` (the owner's lines, then Hata's).
     *
     * @var list<string>
     */
    protected array $labelKeys = [];

    protected string|Closure|null $icon = null;

    protected string|Closure|null $color = null;

    /**
     * How it is drawn: `button`, `link`, `iconButton`, or null for its place's default (a link in a notification, the
     * "⋮" menu on a record, a button elsewhere).
     */
    protected ?string $view = null;

    protected string $size = 'sm';

    protected bool $isOutlined = false;

    protected string|Closure|null $tooltip = null;

    protected string $iconPosition = 'before';

    /**
     * @var array<string, mixed>
     */
    protected array $extraAttributes = [];

    protected string|Closure|null $url = null;

    protected bool $shouldOpenUrlInNewTab = false;

    protected bool $shouldMarkAsRead = false;

    protected bool $shouldMarkAsUnread = false;

    protected bool $shouldClose = false;

    protected bool $belongsToTrash = false;

    protected bool $cancelsParentActions = false;

    protected ?string $event = null;

    /**
     * @var array<string, mixed>
     */
    protected array $eventData = [];

    protected bool|Closure $isVisible = true;

    protected bool|Closure $isHidden = false;

    protected bool|Closure $isDisabled = false;

    protected string|Closure|null $authorization = null;

    /**
     * Hata's own permission of a built-in, checked besides (never replaced by) `authorize()`.
     */
    protected ?Closure $guard = null;

    protected ?Closure $actionCallback = null;

    protected bool|Closure|null $isConfirmationRequired = null;

    protected string|Closure|null $modalHeading = null;

    protected string|Closure|Htmlable|null $modalDescription = null;

    protected string|Closure|null $modalIcon = null;

    protected string|Closure|null $modalIconColor = null;

    protected string|Closure|null $modalSubmitActionLabel = null;

    protected string|Closure|null $modalCancelActionLabel = null;

    protected bool|Closure $hasModalSubmitAction = true;

    protected ?string $modalWidth = null;

    protected bool $isSlideOver = false;

    /**
     * @var array<Action>|Closure
     */
    protected array|Closure $extraModalFooterActions = [];

    protected View|Htmlable|Closure|null $modalContent = null;

    /**
     * @var array<mixed>|Closure|null
     */
    protected array|Closure|null $schema = null;

    /**
     * @var list<Step>
     */
    protected array $steps = [];

    /**
     * @var array<string, mixed>|Closure|null
     */
    protected array|Closure|null $fillForm = null;

    /**
     * @var array<string, list<Closure>>
     */
    protected array $hooks = [];

    protected string|Closure|null $successNotificationTitle = null;

    protected ?Closure $successNotification = null;

    protected string|Closure|null $failureNotificationTitle = null;

    protected ?Closure $failureNotification = null;

    protected string|Closure|null $successRedirectUrl = null;

    protected string|Closure|null $failureRedirectUrl = null;

    // What the runner gives the action for one call or one row: never set by a site.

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
     * `success` or `failure` once the action said so in this call.
     */
    protected ?string $result = null;

    /**
     * The address the action asked the browser to go to in this call.
     */
    protected ?string $redirectTo = null;

    /**
     * The form of `schema()`/`steps()` built for one root, once per call.
     *
     * @var array<string, Form>
     */
    protected array $forms = [];

    public function __construct(protected string $name) {}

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

    // Look

    /**
     * A translation key, a text, or a closure.
     */
    public function label(string|Closure|null $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function icon(string|Closure|null $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * `primary`, `success`, `warning`, `danger`, `info` or `gray`.
     */
    public function color(string|Closure|null $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function button(): static
    {
        $this->view = 'button';

        return $this;
    }

    public function link(): static
    {
        $this->view = 'link';

        return $this;
    }

    /**
     * Drawn as its icon alone (it needs `icon()`), labelled for screen readers and by its tooltip.
     */
    public function iconButton(): static
    {
        $this->view = 'iconButton';

        return $this;
    }

    public function outlined(bool $condition = true): static
    {
        $this->isOutlined = $condition;

        return $this;
    }

    public function size(string $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function tooltip(string|Closure|null $tooltip): static
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    /**
     * `before` (the default) or `after` the label.
     */
    public function iconPosition(string $position): static
    {
        if (! in_array($position, ['before', 'after'], true)) {
            throw new InvalidArgumentException("The action [{$this->name}] takes the icon position before or after, [{$position}] given.");
        }

        $this->iconPosition = $position;

        return $this;
    }

    /**
     * Attributes added to the button or link (`['data-test' => '…']`); never a `wire:` or `x-` one, which would bypass
     * the runner.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function extraAttributes(array $attributes): static
    {
        foreach (array_keys($attributes) as $key) {
            if (preg_match('/\A(wire:|x-|@|:|on)/i', $key) === 1) {
                throw new InvalidArgumentException("The action [{$this->name}] is given the attribute [{$key}]: an action runs through its own call, so no wire:, x-, @, : or on… attribute.");
            }
        }

        $this->extraAttributes = [...$this->extraAttributes, ...$attributes];

        return $this;
    }

    // State

    public function visible(bool|Closure $condition = true): static
    {
        $this->isVisible = $condition;

        return $this;
    }

    public function hidden(bool|Closure $condition = true): static
    {
        $this->isHidden = $condition;

        return $this;
    }

    /**
     * Drawn, but not clickable, and refused when called.
     */
    public function disabled(bool|Closure $condition = true): static
    {
        $this->isDisabled = $condition;

        return $this;
    }

    /**
     * An ability checked through the Gate against the record (or for the user, where there is none), or a closure
     * returning whether the user may.
     */
    public function authorize(string|Closure|null $ability): static
    {
        $this->authorization = $ability;

        return $this;
    }

    /**
     * Hata's own permission of a built-in: it holds besides whatever the site's `authorize()` says, so a site's
     * closure that calls `authorize()` narrows the action, never widens it.
     *
     * @internal Hata's built-in actions
     */
    public function guard(?Closure $guard): static
    {
        $this->guard = $guard;

        return $this;
    }

    /**
     * Marks one of Hata's trash built-ins (restore, delete for good, empty the trash): only such an action is drawn
     * or run on a trash tab, so a site's or a module's action never shows there.
     *
     * @internal Hata's built-in actions
     */
    public function belongsToTrash(bool $condition = true): static
    {
        $this->belongsToTrash = $condition;

        return $this;
    }

    /**
     * Takes the guard and the trash mark of the action it replaces (an override map's closure that returned another
     * action).
     *
     * @internal the override maps
     */
    public function guardLike(Action $action): static
    {
        $this->belongsToTrash = $this->belongsToTrash || $action->belongsToTrash;

        if ($action !== $this && $action->guard !== null) {
            $own = $this->guard;
            $theirs = $action->guard;
            $this->guard = $own === null ? $theirs : fn (): bool => $this->evaluate($theirs) && $this->evaluate($own);
        }

        return $this;
    }

    // Running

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

    /** Marks the notification as read (in the bell; a toast has no stored row and ignores it). */
    public function markAsRead(bool $condition = true): static
    {
        $this->shouldMarkAsRead = $condition;

        return $this;
    }

    /** Marks the notification as unread (in the bell; a toast ignores it). */
    public function markAsUnread(bool $condition = true): static
    {
        $this->shouldMarkAsUnread = $condition;

        return $this;
    }

    /** Closes the toast, or the bell's flyout. */
    public function close(bool $condition = true): static
    {
        $this->shouldClose = $condition;

        return $this;
    }

    /**
     * Fires a browser event on `window` when the action is clicked (a notification's). Never `hata-notify`
     * (`Notification::EVENT`): that event's `icons` map is markup the stack trusts, so only the server may fill it.
     *
     * @param  array<string, mixed>  $data  the event's `detail`
     */
    public function dispatch(string $event, array $data = []): static
    {
        if (preg_match('/\A[A-Za-z0-9_.:-]+\z/', $event) !== 1) {
            throw new InvalidArgumentException("The action [{$this->name}] dispatches [{$event}]: an event name has only letters, digits, '_', '.', ':' and '-'.");
        }

        if ($event === Notification::EVENT) {
            throw new InvalidArgumentException("The action [{$this->name}] dispatches [{$event}]: that event is the toast stack's own, filled only by the server.");
        }

        $this->event = $event;
        $this->eventData = $data;

        return $this;
    }

    // Modal

    /**
     * Closing this action (Cancel, Escape, a click outside) closes the actions it was mounted on too: a footer action
     * or a field action inside another action's modal that ends the whole flow (Filament's `cancelParentActions()`).
     */
    public function cancelParentActions(bool $condition = true): static
    {
        $this->cancelsParentActions = $condition;

        return $this;
    }

    public function shouldCancelParentActions(): bool
    {
        return $this->cancelsParentActions;
    }

    public function requiresConfirmation(bool|Closure $condition = true): static
    {
        $this->isConfirmationRequired = $condition;

        return $this;
    }

    public function modalHeading(string|Closure|null $heading): static
    {
        $this->modalHeading = $heading;

        return $this;
    }

    public function modalDescription(string|Closure|Htmlable|null $description): static
    {
        $this->modalDescription = $description;

        return $this;
    }

    public function modalIcon(string|Closure|null $icon): static
    {
        $this->modalIcon = $icon;

        return $this;
    }

    public function modalIconColor(string|Closure|null $color): static
    {
        $this->modalIconColor = $color;

        return $this;
    }

    public function modalSubmitActionLabel(string|Closure|null $label): static
    {
        $this->modalSubmitActionLabel = $label;

        return $this;
    }

    public function modalCancelActionLabel(string|Closure|null $label): static
    {
        $this->modalCancelActionLabel = $label;

        return $this;
    }

    /**
     * `modalSubmitAction(false)` leaves the submit button out (a modal that only shows something).
     */
    public function modalSubmitAction(bool|Closure $condition = true): static
    {
        $this->hasModalSubmitAction = $condition;

        return $this;
    }

    /**
     * `sm` … `7xl`; by default `md` for a confirmation, `lg` for a form, `md` for a slide-over.
     */
    public function modalWidth(?string $width): static
    {
        if ($width !== null && ! in_array($width, self::MODAL_WIDTHS, true)) {
            throw new InvalidArgumentException("The action [{$this->name}] takes a modal width of ".implode(', ', self::MODAL_WIDTHS).", [{$width}] given.");
        }

        $this->modalWidth = $width;

        return $this;
    }

    /**
     * Opens the modal as a panel from the side (a flyout) instead of centred.
     */
    public function slideOver(bool $condition = true): static
    {
        $this->isSlideOver = $condition;

        return $this;
    }

    /**
     * Actions drawn beside Submit in the modal's footer; clicked, each mounts on top of this one (its modal over this
     * one's, this one's data kept).
     *
     * @param  array<Action>|Closure  $actions
     */
    public function extraModalFooterActions(array|Closure $actions): static
    {
        $this->extraModalFooterActions = $actions;

        return $this;
    }

    /**
     * A view or markup drawn in the modal, above the form.
     */
    public function modalContent(View|Htmlable|Closure|null $content): static
    {
        $this->modalContent = $content;

        return $this;
    }

    // Form

    /**
     * The fields (and sections) of the action's form, in its modal; their validated values are `$data`.
     *
     * @param  array<mixed>|Closure  $components
     */
    public function schema(array|Closure $components): static
    {
        $this->schema = $components;

        return $this;
    }

    /**
     * The form's first values: an array, or a closure returning one (given `$record`).
     *
     * @param  array<string, mixed>|Closure  $data
     */
    public function fillForm(array|Closure $data): static
    {
        $this->fillForm = $data;

        return $this;
    }

    /**
     * The form in steps (`Hata\Forms\Components\Step`), in place of `schema()`.
     *
     * @param  array<array-key, mixed>  $steps
     */
    public function steps(array $steps): static
    {
        foreach ($steps as $step) {
            if (! $step instanceof Step) {
                throw new InvalidArgumentException("The action [{$this->name}] is given ".get_debug_type($step).' in steps(): give Step::make() objects.');
            }
        }

        /** @var list<Step> $steps */
        $steps = array_values($steps);
        $this->steps = $steps;

        return $this;
    }

    // Lifecycle

    public function before(Closure $callback): static
    {
        return $this->hook('before', $callback);
    }

    public function after(Closure $callback): static
    {
        return $this->hook('after', $callback);
    }

    public function beforeFormFilled(Closure $callback): static
    {
        return $this->hook('beforeFormFilled', $callback);
    }

    public function afterFormFilled(Closure $callback): static
    {
        return $this->hook('afterFormFilled', $callback);
    }

    public function beforeFormValidated(Closure $callback): static
    {
        return $this->hook('beforeFormValidated', $callback);
    }

    public function afterFormValidated(Closure $callback): static
    {
        return $this->hook('afterFormValidated', $callback);
    }

    /**
     * Stops the action: its modal stays open, with its data (Filament's).
     *
     * @throws Halt always
     */
    public function halt(): never
    {
        throw new Halt;
    }

    /**
     * Stops the action and closes its modal (Filament's).
     *
     * @throws Halt always
     */
    public function cancel(): never
    {
        throw new Halt(closesModal: true);
    }

    // Result

    public function successNotificationTitle(string|Closure|null $title): static
    {
        $this->successNotificationTitle = $title;

        return $this;
    }

    /**
     * Changes the success notification (`fn (Notification $notification) => $notification->body(…)`), or returns
     * another one.
     */
    public function successNotification(?Closure $notification): static
    {
        $this->successNotification = $notification;

        return $this;
    }

    public function failureNotificationTitle(string|Closure|null $title): static
    {
        $this->failureNotificationTitle = $title;

        return $this;
    }

    public function failureNotification(?Closure $notification): static
    {
        $this->failureNotification = $notification;

        return $this;
    }

    public function successRedirectUrl(string|Closure|null $url): static
    {
        $this->successRedirectUrl = $url;

        return $this;
    }

    public function failureRedirectUrl(string|Closure|null $url): static
    {
        $this->failureRedirectUrl = $url;

        return $this;
    }

    /**
     * Says the action succeeded: its success notification is sent and its success address followed (called by the
     * runner after the action unless the action said so itself).
     */
    public function success(): void
    {
        $this->result = 'success';
        $this->notify($this->successNotificationTitle, $this->successNotification, success: true);
        $this->redirectIfAsked($this->successRedirectUrl);
    }

    /**
     * Says the action failed: its failure notification is sent and its failure address followed.
     */
    public function failure(): void
    {
        $this->result = 'failure';
        $this->notify($this->failureNotificationTitle, $this->failureNotification, success: false);
        $this->redirectIfAsked($this->failureRedirectUrl);
    }

    // What the runner gives the action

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
     * @internal the runner: the form's validated values
     *
     * @param  array<string, mixed>  $data
     */
    public function formData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * The translation keys tried for an action without `label()`.
     *
     * @internal `ActionList::compile()`
     *
     * @param  list<string>  $keys
     */
    public function labelKeys(array $keys): static
    {
        $this->labelKeys = $keys;

        return $this;
    }

    // Reading

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Its `label()`, else the first of its owner's and Hata's lines there is, else its name as a sentence
     * (`forceDelete` is "Force delete").
     */
    public function getLabel(): string
    {
        if ($this->label !== null) {
            return VendorTranslations::label((string) $this->evaluate($this->label));
        }

        foreach ([...$this->labelKeys, "hata::actions.{$this->name}"] as $key) {
            if (Lang::has($key) && is_string($line = __($key))) {
                return $line;
            }
        }

        return Str::of($this->name)->snake()->replace(['_', '-'], ' ')->ucfirst()->toString();
    }

    public function getIcon(): ?string
    {
        $icon = $this->evaluate($this->icon);

        return is_string($icon) && $icon !== '' ? $icon : null;
    }

    public function getColor(): ?string
    {
        $color = $this->evaluate($this->color);

        return is_string($color) ? $color : null;
    }

    public function getView(): ?string
    {
        return $this->view;
    }

    public function getSize(): string
    {
        return $this->size;
    }

    public function isOutlined(): bool
    {
        return $this->isOutlined;
    }

    public function getTooltip(): ?string
    {
        $tooltip = $this->evaluate($this->tooltip);

        return is_string($tooltip) ? VendorTranslations::label($tooltip) : null;
    }

    public function getIconPosition(): string
    {
        return $this->iconPosition;
    }

    /**
     * @return array<string, mixed>
     */
    public function getExtraAttributes(): array
    {
        return $this->extraAttributes;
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

    /**
     * Whether it is shown: `visible()` and not `hidden()`; on a trash tab only Hata's trash built-ins are.
     */
    public function isHidden(): bool
    {
        if (! $this->belongsToTrash && ($this->context?->isTrash() ?? false)) {
            return true;
        }

        return ! $this->evaluate($this->isVisible) || (bool) $this->evaluate($this->isHidden);
    }

    public function isDisabled(): bool
    {
        return (bool) $this->evaluate($this->isDisabled);
    }

    /**
     * Whether the signed-in user may: Hata's guard, then the site's `authorize()`.
     */
    public function isAuthorized(): bool
    {
        if ($this->guard !== null && ! $this->evaluate($this->guard)) {
            return false;
        }

        if ($this->authorization instanceof Closure) {
            return (bool) $this->evaluate($this->authorization);
        }

        if (is_string($this->authorization)) {
            $user = $this->user();

            return $user !== null && ($this->record !== null
                ? Gate::forUser($user)->allows($this->authorization, $this->record)
                : Gate::forUser($user)->allows($this->authorization));
        }

        return true;
    }

    /**
     * Whether it is drawn for the record it is given: shown and allowed (a disabled one is drawn, not clickable).
     */
    public function isVisibleForUser(): bool
    {
        return ! $this->isHidden() && $this->isAuthorized();
    }

    /**
     * Whether it opens a modal: a confirmation, a form, steps or content of its own.
     */
    /**
     * Whether it opens a modal before it runs: a confirmation, a form, steps, content, or a heading or description of
     * its own (as Filament's, a description alone asks first).
     */
    public function hasModal(): bool
    {
        return $this->isConfirmationRequired() || $this->schema !== null || $this->steps !== [] || $this->modalContent !== null
            || $this->modalHeading !== null || $this->modalDescription !== null;
    }

    /**
     * Whether it asks first: `requiresConfirmation()`, else a `danger` one that runs on the server (`action()`, not a
     * link) asks unless `requiresConfirmation(false)` says otherwise.
     */
    public function isConfirmationRequired(): bool
    {
        if ($this->isConfirmationRequired === null) {
            return $this->url === null && $this->actionCallback !== null && $this->getColor() === 'danger';
        }

        return (bool) $this->evaluate($this->isConfirmationRequired);
    }

    public function hasForm(): bool
    {
        return $this->schema !== null || $this->steps !== [];
    }

    public function getModalHeading(): string
    {
        $heading = $this->evaluate($this->modalHeading);

        return is_string($heading) ? VendorTranslations::label($heading) : $this->getLabel();
    }

    public function getModalDescription(): string|Htmlable|null
    {
        $description = $this->evaluate($this->modalDescription);

        return match (true) {
            $description instanceof Htmlable => $description,
            is_string($description) => VendorTranslations::label($description, ['title' => $this->recordTitle()]),
            $this->isConfirmationRequired() && ! $this->hasForm() => (string) __('hata::actions.modal.confirm'),
            default => null,
        };
    }

    public function getModalIcon(): ?string
    {
        $icon = $this->evaluate($this->modalIcon);

        if (is_string($icon)) {
            return $icon;
        }

        return $this->isConfirmationRequired() ? ($this->getColor() === 'danger' ? 'exclamation-triangle' : 'question-mark-circle') : null;
    }

    public function getModalIconColor(): string
    {
        $color = $this->evaluate($this->modalIconColor);

        return is_string($color) ? $color : ($this->getColor() ?? 'primary');
    }

    public function getModalSubmitActionLabel(): string
    {
        $label = $this->evaluate($this->modalSubmitActionLabel);

        return match (true) {
            is_string($label) => VendorTranslations::label($label),
            $this->isConfirmationRequired() && ! $this->hasForm() => __('hata::actions.modal.confirm_submit'),
            default => __('hata::actions.modal.submit'),
        };
    }

    public function getModalCancelActionLabel(): string
    {
        $label = $this->evaluate($this->modalCancelActionLabel);

        return is_string($label) ? VendorTranslations::label($label) : __('hata::actions.modal.cancel');
    }

    public function hasModalSubmitAction(): bool
    {
        return (bool) $this->evaluate($this->hasModalSubmitAction);
    }

    public function getModalWidth(): string
    {
        return $this->modalWidth ?? ($this->hasForm() ? 'lg' : 'md');
    }

    public function isSlideOver(): bool
    {
        return $this->isSlideOver;
    }

    /**
     * @return list<Action>
     */
    public function getExtraModalFooterActions(): array
    {
        $actions = $this->evaluate($this->extraModalFooterActions);
        $footer = [];

        foreach (is_array($actions) ? $actions : [] as $key => $action) {
            // a footer action is checked as a header one: it links, runs or opens a modal, and is never a BulkAction
            $problem = $action instanceof Action ? $action->problemIn(ActionPlace::Header) : 'is '.get_debug_type($action).', not an Action.';

            if ($problem !== null) {
                $name = $action instanceof Action ? $action->getName() : $key;

                throw new InvalidArgumentException("The action [{$this->name}]'s footer action [{$name}] {$problem}");
            }

            $footer[] = $action;
        }

        return $footer;
    }

    /**
     * The footer action of this name, given what this action is given.
     */
    public function findExtraModalFooterAction(string $name): ?Action
    {
        foreach ($this->getExtraModalFooterActions() as $action) {
            if ($action->getName() === $name) {
                return $action->record($this->record)->records($this->records)->livewire($this->livewire)->listContext($this->context);
            }
        }

        return null;
    }

    public function getModalContent(): View|Htmlable|null
    {
        $content = $this->evaluate($this->modalContent);

        return $content instanceof View || $content instanceof Htmlable ? $content : null;
    }

    /**
     * @return list<Step>
     */
    public function getSteps(): array
    {
        return $this->steps;
    }

    /**
     * The action's form bound to the component at the root (`mountedActionsData.0`): its `schema()`, or every step's
     * fields; null without one. Built once per root.
     *
     * @throws InvalidArgumentException when a field may not be in an action's form
     */
    public function getForm(Component $livewire, string $root): ?Form
    {
        if (! $this->hasForm()) {
            return null;
        }

        if (isset($this->forms[$root])) {
            return $this->forms[$root];
        }

        $components = $this->steps !== []
            ? array_merge(...array_map(fn (Step $step): array => $step->getComponents($this->evaluate(...)), $this->steps))
            : $this->evaluate($this->schema);

        $form = Form::make(is_array($components) ? $components : [], FormPlace::Action, "the action [{$this->name}]")
            ->livewire($livewire)
            ->statePath($root);

        return $this->forms[$root] = $form;
    }

    /**
     * The form of one step's fields alone, for Next (bound at the same root).
     */
    public function getStepForm(int $step, Component $livewire, string $root): ?Form
    {
        $components = isset($this->steps[$step]) ? $this->steps[$step]->getComponents($this->evaluate(...)) : null;

        return $components === null ? null : Form::make($components, FormPlace::Action, "the action [{$this->name}]")->livewire($livewire)->statePath($root);
    }

    /**
     * The form's first values: `fillForm()`'s, evaluated.
     *
     * @return array<string, mixed>
     */
    public function getFillData(): array
    {
        $data = $this->evaluate($this->fillForm);

        return is_array($data) ? $data : [];
    }

    /**
     * Calls the hooks of one stage (`before`, `afterFormFilled`, …), in the order they were given.
     *
     * @internal the runner
     */
    public function callHooks(string $stage): void
    {
        foreach ($this->hooks[$stage] ?? [] as $hook) {
            $this->evaluate($hook);
        }
    }

    /**
     * Runs the action's closure (`before`, the action, `after`): what the closure returned.
     *
     * @internal the runner
     */
    public function call(): mixed
    {
        $this->callHooks('before');
        $result = $this->actionCallback !== null ? $this->evaluate($this->actionCallback) : null;
        $this->callHooks('after');

        return $result;
    }

    /**
     * What the action said of its call: `success`, `failure` or null.
     *
     * @internal the runner
     */
    public function getResult(): ?string
    {
        return $this->result;
    }

    /**
     * The address the action asked to go to in this call, or null.
     *
     * @internal the runner
     */
    public function getRedirect(): ?string
    {
        return $this->redirectTo;
    }

    /**
     * Sets the success notification's title from a text the action returned, when it has none of its own.
     *
     * @internal the runner (Hata's lists always showed a returned text as a success toast)
     */
    public function successTitleFallback(string $title): void
    {
        $this->successNotificationTitle ??= $title;
    }

    /**
     * Asks the browser to go to an address after the call (a closure's `RedirectResponse`).
     *
     * @internal the runner
     */
    public function redirectAfter(string $url): void
    {
        $this->redirectTo = $url;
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

    // Where it is valid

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

    // Notifications

    /**
     * @return array{name: string, label: string, icon: ?string, color: ?string, view: string, size: string, url: ?string, shouldOpenUrlInNewTab: bool, shouldMarkAsRead: bool, shouldMarkAsUnread: bool, shouldClose: bool, event: ?string, eventData: array<string, mixed>}
     */
    public function toArray(): array
    {
        $icon = $this->getIcon();
        $view = $this->view ?? 'link';

        if ($icon !== null && preg_match('/\A[a-z0-9-]+\z/', $icon) !== 1) {
            throw new InvalidArgumentException("The action [{$this->name}] has the icon [{$icon}]: an icon is a Flux icon name (a-z, 0-9 and '-').");
        }

        self::assertIn($this->getColor(), self::COLORS, 'colour');
        self::assertIn($this->size, self::SIZES, 'size');
        self::assertIn($view, self::VIEWS, 'view');

        return [
            'name' => $this->name,
            'label' => $this->getLabel(),
            'icon' => $icon,
            'color' => $this->getColor(),
            'view' => $view,
            'size' => $this->size,
            'url' => $this->getUrl(),
            'shouldOpenUrlInNewTab' => $this->shouldOpenUrlInNewTab,
            'shouldMarkAsRead' => $this->shouldMarkAsRead,
            'shouldMarkAsUnread' => $this->shouldMarkAsUnread,
            'shouldClose' => $this->shouldClose,
            'event' => $this->event,
            'eventData' => $this->eventData,
        ];
    }

    /**
     * An action from its array (a session list, an event, a stored row); its address is checked again.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): static
    {
        $action = (new static((string) ($data['name'] ?? 'action')))
            ->label(isset($data['label']) ? (string) $data['label'] : null)
            ->icon(isset($data['icon']) ? (string) $data['icon'] : null)
            ->color(isset($data['color']) ? (string) $data['color'] : null)
            ->size(isset($data['size']) ? (string) $data['size'] : 'sm')
            ->url(isset($data['url']) ? (string) $data['url'] : null, (bool) ($data['shouldOpenUrlInNewTab'] ?? false))
            ->markAsRead((bool) ($data['shouldMarkAsRead'] ?? false))
            ->markAsUnread((bool) ($data['shouldMarkAsUnread'] ?? false))
            ->close((bool) ($data['shouldClose'] ?? false));

        $action->view = isset($data['view']) ? (string) $data['view'] : 'link';

        if (isset($data['event'])) {
            $action->dispatch((string) $data['event'], is_array($data['eventData'] ?? null) ? $data['eventData'] : []);
        }

        return $action;
    }

    /**
     * The address when it is a web address (`http`, `https`), protocol-relative to this host, or relative; anything
     * else (`javascript:`, `data:`, `mailto:`, another host without a scheme, a backslash or a control character a
     * browser would strip or read as a slash) throws.
     */
    public static function safeUrl(string $url): string
    {
        $refuse = fn (): InvalidArgumentException => new InvalidArgumentException("The address [{$url}] is not allowed in an action: use an http(s), mailto: or tel: address or a relative one.");

        if ($url === '' || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            throw $refuse();
        }

        if (str_starts_with($url, '//')) {
            $host = parse_url('http:'.$url, PHP_URL_HOST);

            if (! is_string($host) || ! in_array(strtolower($host), self::ownHosts(), true)) {
                throw $refuse();
            }

            return $url;
        }

        if (preg_match('/\A([A-Za-z][A-Za-z0-9+.-]*):/', $url, $match) === 1 && ! in_array(strtolower($match[1]), ['http', 'https', 'mailto', 'tel'], true)) {
            throw $refuse();
        }

        return $url;
    }

    /**
     * Clones keep their own forms (a compiled list's actions are copies of the registries').
     */
    public function __clone()
    {
        $this->forms = [];
    }

    protected function hook(string $stage, Closure $callback): static
    {
        $this->hooks[$stage][] = $callback;

        return $this;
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

    private function user(): ?HataUser
    {
        $user = Auth::user();

        return $user instanceof HataUser ? $user : null;
    }

    private function notify(string|Closure|null $title, ?Closure $change, bool $success): void
    {
        $title = $this->evaluate($title);

        if (! is_string($title) && $change === null) {
            return;
        }

        $notification = Notification::make()->title(is_string($title) ? VendorTranslations::label($title) : null);
        $notification = $success ? $notification->success() : $notification->danger();

        if ($change !== null) {
            $changed = $this->evaluate($change, ['notification' => $notification], [Notification::class => $notification]);
            $notification = $changed instanceof Notification ? $changed : $notification;
        }

        $notification->send();
    }

    private function redirectIfAsked(string|Closure|null $url): void
    {
        $url = $this->evaluate($url);

        if (is_string($url) && $url !== '') {
            $this->redirectTo = $url;
        }
    }

    /**
     * @return list<string>
     */
    private static function ownHosts(): array
    {
        $hosts = [parse_url((string) config('app.url'), PHP_URL_HOST)];

        if (app()->bound('request')) {
            $hosts[] = request()->getHost();
        }

        return array_values(array_unique(array_map(strtolower(...), array_filter($hosts, is_string(...)))));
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
