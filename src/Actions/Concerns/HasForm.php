<?php

namespace Hata\Actions\Concerns;

use Closure;
use Hata\Actions\Action;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Step;
use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Resources\ResourceForm;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Component;

/**
 * An action's form in its modal: `schema()` or `steps()`, filled by `fillForm()`, bound at the runner's state root.
 *
 * @mixin Action
 */
trait HasForm
{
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

    protected ?Closure $mountUsing = null;

    /**
     * The form of `schema()`/`steps()` built for one root, once per call.
     *
     * @var array<string, Form>
     */
    protected array $forms = [];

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
     * Labels the action's form (`Form::labelsUsing()`): a field's `label()`, else its owner's line beside the action's
     * own (`hata_resources.<key>.fields.<name>` for an action labelled from `hata_resources.<key>.actions.<name>`,
     * `hata_pages.<key>.fields.<name>` on a page), else the content lines a field reads anywhere
     * (`Field::ownLabelKey()`), else the headline of its name, never a raw key. A `Placeholder`'s heading is its
     * `label()`, else the owner's line, else none.
     */
    private function labelled(Form $form): Form
    {
        $found = function (string $name): ?string {
            foreach ($this->labelKeys as $key) {
                $line = Str::beforeLast($key, '.actions.').'.fields.'.$name;

                if (str_contains($key, '.actions.') && Lang::has($line)) {
                    return $line;
                }
            }

            return null;
        };
        $labelKey = function (Field $field) use ($found): ?string {
            if ($field->labelKey !== null) {
                return $field->labelKey;
            }

            $line = $found(ResourceForm::labelName($field)) ?? $field->ownLabelKey();

            return Lang::has($line) ? $line : null;
        };

        return $form->labelsUsing(
            function (Field $field) use ($labelKey): string {
                $line = $labelKey($field);

                return $line !== null ? VendorTranslations::fieldLabel($line) : Str::headline(ResourceForm::labelName($field));
            },
            function (Placeholder $field) use ($found): ?string {
                if ($field->labelKey !== null) {
                    return $field->heading();
                }

                $line = $found($field->name);

                return $line !== null ? VendorTranslations::label($line) : null;
            },
            fn (Field $field): string => $labelKey($field) ?? $field->ownLabelKey(),
        );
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
     * What mounting the action does in place of filling its form from `fillForm()` (Filament's `mountUsing()`): given
     * `$form` (null without one) and what the action is given; with `modalContent()` it prepares what the content
     * draws.
     */
    public function mountUsing(?Closure $callback): static
    {
        $this->mountUsing = $callback;

        return $this;
    }

    /**
     * Fills the form at the mount: `mountUsing()`, else `fillForm()`'s values.
     *
     * @internal the runner
     */
    public function mount(?Form $form): void
    {
        if ($this->mountUsing !== null) {
            $this->evaluate($this->mountUsing, ['form' => $form], [Form::class => $form]);

            return;
        }

        $form?->fill($this->getFillData());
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

    public function hasForm(): bool
    {
        return $this->schema !== null || $this->steps !== [];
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

        return $this->forms[$root] = $this->labelled($form);
    }

    /**
     * The form of one step's fields alone, for Next (bound at the same root).
     */
    public function getStepForm(int $step, Component $livewire, string $root): ?Form
    {
        $components = isset($this->steps[$step]) ? $this->steps[$step]->getComponents($this->evaluate(...)) : null;

        return $components === null ? null : $this->labelled(Form::make($components, FormPlace::Action, "the action [{$this->name}]")->livewire($livewire)->statePath($root));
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
}
