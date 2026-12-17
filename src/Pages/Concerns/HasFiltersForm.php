<?php

namespace Hata\Pages\Concerns;

use Hata\Forms\Form;
use Hata\Forms\FormPlace;
use Hata\Pages\Page;
use Hata\Panels\CurrentPanel;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/**
 * A dashboard's filters form (Filament's `HasFiltersForm`): a second form of the page on the shared form core, its
 * fields from `filtersForm()`, its state in `$filters` (state path `filters`), every field live, so a change re-renders
 * the page and its widgets get the new state through their reactive `$pageFilters`. Labelled as the page's form is
 * (the site's `hata_pages.<key>.fields.<name>`); `FormPlace::DashboardFilters` refuses what does not fit a filters bar
 * (files, rich text, rows, links, field code).
 *
 * With `$persistsFiltersInSession` (the default) the state is kept in the session per panel and dashboard
 * (`hata.dashboard.<panel>.<key>.filters`) and filled from it on mount. A value that is no longer valid (an option
 * removed in code since it was kept, a value forged in a request) is dropped for the field's default, on mount and on
 * each change, never passed to the widgets nor shown as an error. Costs the form's build and its rules on mount and
 * on each change of a filter; nothing else. An empty `filtersForm()` draws no bar.
 *
 * @phpstan-require-extends Page
 */
trait HasFiltersForm
{
    /**
     * The filters form state: field name → form value.
     *
     * @var array<string, mixed>
     */
    public array $filters = [];

    /**
     * Whether the filters are kept in the session, per panel and dashboard.
     */
    protected bool $persistsFiltersInSession = true;

    /**
     * The filters form of this request, built once.
     */
    private ?Form $boundFiltersForm = null;

    /**
     * The fields of the filters form (a `Select`, a `DatePicker`, a `TextInput`…, in sections too); none (the
     * default) draws no filters bar. Read on the page's own requests only.
     *
     * @return list<mixed>
     */
    public function filtersForm(): array
    {
        return [];
    }

    /**
     * The filters form, bound to the page with its state in `filters`, every field live.
     */
    public function getFiltersForm(): Form
    {
        if ($this->boundFiltersForm !== null) {
            return $this->boundFiltersForm;
        }

        $form = Form::make($this->filtersForm(), FormPlace::DashboardFilters, "the filters of the dashboard [{$this->key()}]")
            ->statePath('filters')
            ->labelsUsing(...$this->formLabels());

        foreach ($form->valueFields() as $field) {
            if (! $field->isLive) {
                $field->live();
            }
        }

        return $this->boundFiltersForm = $form->livewire($this, fn () => $this->formContext());
    }

    /**
     * Whether the filters form has a field: the page draws the filters bar.
     */
    public function hasFiltersForm(): bool
    {
        return $this->getFiltersForm()->fields() !== [];
    }

    /**
     * After the page's own `mount()`: the defaults, with the kept values that are still valid over them.
     */
    public function mountHasFiltersForm(): void
    {
        $form = $this->getFiltersForm();

        if ($form->fields() === []) {
            return;
        }

        $form->fill();
        $defaults = $this->nestedFilters($this->filters);
        $kept = $this->persistsFiltersInSession ? session($this->filtersSessionKey()) : null;
        $this->filters = is_array($kept) ? $this->validFilters($this->overDefaults($kept, $defaults), $defaults) : $defaults;
    }

    /**
     * After Livewire updated a filter (a trait hook, refused from the browser): an invalid value goes back to the
     * field's default, and the state is kept in the session.
     */
    public function updatedHasFiltersForm(string $path): void
    {
        if ($path !== 'filters' && ! str_starts_with($path, 'filters.')) {
            return;
        }

        $form = $this->getFiltersForm();
        $defaults = $this->nestedFilters($form->stateFor(null));
        $this->filters = $this->validFilters($this->overDefaults($this->filters, $defaults), $defaults);

        if ($this->persistsFiltersInSession) {
            session()->put($this->filtersSessionKey(), $this->filters);
        }
    }

    /**
     * Where the filters are kept: `hata.dashboard.<panel>.<key>.filters`.
     */
    public function filtersSessionKey(): string
    {
        $panel = app(CurrentPanel::class)->get()?->getId() ?? 'admin';

        return "hata.dashboard.{$panel}.{$this->key()}.filters";
    }

    /**
     * The form's state with a dotted field name (`range.from`) nested, as the browser's `filters.range.from` and the
     * rules read it.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function nestedFilters(array $state): array
    {
        $nested = [];

        foreach ($this->getFiltersForm()->valueFields() as $field) {
            data_set($nested, $field->name, array_key_exists($field->name, $state) ? $state[$field->name] : data_get($state, $field->name));
        }

        return $nested;
    }

    /**
     * The defaults (nested) with the given value of each field over its own, by the field's name: anything no field
     * names is dropped, a nested field the given state leaves out keeps its default.
     *
     * @param  array<array-key, mixed>  $given
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function overDefaults(array $given, array $defaults): array
    {
        $state = $defaults;

        foreach ($this->getFiltersForm()->valueFields() as $field) {
            if (Arr::has($given, $field->name)) {
                data_set($state, $field->name, data_get($given, $field->name));
            }
        }

        return $state;
    }

    /**
     * The state with each field whose value fails its rules set back to its default.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function validFilters(array $state, array $defaults): array
    {
        $form = $this->getFiltersForm();
        $failed = Validator::make(['filters' => $state], $form->rules())->errors()->keys();

        if ($failed === []) {
            return $state;
        }

        foreach ($form->valueFields() as $field) {
            $path = 'filters.'.$field->name;

            if (array_any($failed, fn (string $key): bool => $key === $path || str_starts_with($key, $path.'.'))) {
                data_set($state, $field->name, data_get($defaults, $field->name));
            }
        }

        return $state;
    }
}
