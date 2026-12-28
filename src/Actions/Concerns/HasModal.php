<?php

namespace Hata\Actions\Concerns;

use Closure;
use Hata\Actions\Action;
use Hata\Actions\ActionPlace;
use Hata\Actions\BulkAction;
use Hata\Forms\Form;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * An action's modal: a confirmation, its heading, description, icon, buttons, width, slide-over, extra footer actions and content.
 *
 * @mixin Action
 */
trait HasModal
{
    protected bool $cancelsParentActions = false;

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

    /**
     * Whether it opens a modal before it runs: a confirmation, a form, steps, content, or a heading or description of
     * its own (as Filament's, a description alone asks first).
     */
    public function hasModal(): bool
    {
        // a question asked only when the closure says so: its words alone open nothing
        $hasWords = ! $this->isConfirmationRequired instanceof Closure && ($this->modalHeading !== null || $this->modalDescription !== null);

        return $hasWords || $this->isConfirmationRequired() || $this->schema !== null || $this->steps !== [] || $this->modalContent !== null;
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
     * The footer misfits already logged in this process.
     *
     * @var array<string, true>
     */
    private static array $loggedFooterProblems = [];

    /**
     * The extra footer actions that fit (each checked as a header one: it links, runs or opens a modal, and is never a
     * `BulkAction`). A misfit is a registration mistake: thrown in `local`/`testing`, logged once per process and left out
     * elsewhere, so a production modal still opens. A list checks a footer given as an array when it is compiled
     * (`footerProblem()`).
     *
     * @return list<Action>
     */
    public function getExtraModalFooterActions(): array
    {
        $actions = $this->evaluate($this->extraModalFooterActions);
        $footer = [];

        foreach (is_array($actions) ? $actions : [] as $key => $action) {
            $problem = self::footerActionProblem($key, $action);

            if ($problem !== null) {
                if (app()->environment('local', 'testing')) {
                    throw new InvalidArgumentException("The action [{$this->name}]'s footer action {$problem}");
                }

                $message = "The action [{$this->name}]'s footer action {$problem}";

                // once per process: the modal asks its footer on every draw
                if (! isset(self::$loggedFooterProblems[$message])) {
                    self::$loggedFooterProblems[$message] = true;
                    Log::warning($message);
                }

                continue;
            }

            /** @var Action $action */
            $footer[] = $action;
        }

        return $footer;
    }

    /**
     * What is wrong with the footer actions given as an array (none for a closure, read per request), or null.
     *
     * @internal `ActionList::compile()`
     */
    public function footerProblem(): ?string
    {
        if (! is_array($this->extraModalFooterActions)) {
            return null;
        }

        foreach ($this->extraModalFooterActions as $key => $action) {
            if (($problem = self::footerActionProblem($key, $action)) !== null) {
                return 'has the footer action '.$problem;
            }
        }

        return null;
    }

    private static function footerActionProblem(int|string $key, mixed $action): ?string
    {
        $problem = $action instanceof Action ? $action->problemIn(ActionPlace::Header) : 'is '.get_debug_type($action).', not an Action.';

        return $problem === null ? null : '['.($action instanceof Action ? $action->getName() : $key).'] '.$problem;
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
}
