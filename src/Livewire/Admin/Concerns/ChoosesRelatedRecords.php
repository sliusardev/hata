<?php

namespace Hata\Livewire\Admin\Concerns;

use Hata\Contracts\HataUser;
use Hata\Forms\Components\Relationships\BelongsToSelect;
use Hata\Panels\CurrentPanel;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Localization\Language;
use Hata\Support\Resources\ResourcePaths;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;

/**
 * The `BelongsToSelect` fields of a resource's form inside a component (the resource's form page, a relation manager's
 * dialog over its related resource's form): each decided once to be a select (its choices read on every render, one
 * query each) or a search dialog (`searchRelated()`, and on a render only the chosen record's name), the choices'
 * public paths for the Address card, and the hint when nothing can be chosen in the record's language. The field
 * view (`partials/admin/resources/fields/belongs-to`) reads them from the component.
 */
trait ChoosesRelatedRecords
{
    /**
     * Whether each `BelongsToSelect` field searches its records in a dialog (more than `BelongsToSelect::SELECT_LIMIT`
     * of them) rather than offering them in a select, by field name: decided once when the page opens, so a later
     * render of a dialog field never reads its choices again.
     *
     * @var array<string, bool>
     */
    #[Locked]
    public array $relatedSearch = [];

    /**
     * The choices of the `BelongsToSelect` fields for this render, by field name.
     *
     * @var array<string, array<int, string>>
     */
    private array $relatedOptions = [];

    /**
     * The name of the related record each `BelongsToSelect` field stores when it is not among its choices (in the
     * trash), by field name, read once per request (null: none to add).
     *
     * @var array<string, string|null>
     */
    private array $storedChoices = [];

    /**
     * The public paths of the choices of the `BelongsToSelect` fields that file the record under a parent on the
     * public site (`addressParentKeys()`), read with the choices in the same query, by field name: the Address card's
     * prefix follows the select in the browser through them (`data-path`).
     *
     * @var array<string, array<int, string>>
     */
    private array $relatedPaths = [];

    /**
     * Up to `BelongsToSelect::SEARCH_LIMIT` records the relation's field may choose that match the term, in order, for its
     * search dialog. One query; nothing for a read-only form or a relation the form has no field for.
     *
     * A field that files the record under a parent on the public site also gives each record's path (`path`), for
     * the Address card's prefix.
     *
     * @return list<array{id: int, label: string, path?: string}>
     */
    #[Renderless]
    public function searchRelated(string $field, string $term): array
    {
        $relation = $this->form instanceof ResourceForm ? $this->form->belongsTo($field) : null;

        if ($relation === null || $this->choosingReadOnly()) {
            return [];
        }

        $found = [];

        $paths = $this->isAddressParent($relation) ? [] : null;

        foreach ($relation->search($this->choosingResource(), $this->choosingRecord(), mb_substr($term, 0, 100), $paths) as $id => $label) {
            $found[] = ['id' => $id, 'label' => $label, ...($paths !== null ? ['path' => $paths[$id] ?? ''] : [])];
        }

        return $found;
    }

    /**
     * Whether a `BelongsToSelect` field searches its records in a dialog, as decided when the page opened (or on its
     * first render, for a page that opened without the base `mount()`).
     */
    public function relatedSearches(BelongsToSelect $field): bool
    {
        if (! array_key_exists($field->name, $this->relatedSearch)) {
            $this->decideRelatedMode($field);
        }

        return $this->relatedSearch[$field->name];
    }

    /**
     * The choices of a select `BelongsToSelect` field (key => display value, at most `BelongsToSelect::SELECT_LIMIT`),
     * read once per render; none for a field that searches in a dialog, which never reads them.
     *
     * @return array<int, string>
     */
    public function relatedOptions(BelongsToSelect $field): array
    {
        if ($this->relatedSearches($field)) {
            return [];
        }

        $options = $this->relatedOptions[$field->name] ??= $this->readOptions($field);
        $options = array_slice($options, 0, BelongsToSelect::SELECT_LIMIT, true);
        $stored = $this->choosingStored()?->getOriginal($field->name);

        // The record keeps a related record that can no longer be chosen (in the trash): offer it, marked, so the
        // select still shows it.
        if (is_numeric($stored) && ! array_key_exists((int) $stored, $options)) {
            if (! array_key_exists($field->name, $this->storedChoices)) {
                $this->storedChoices[$field->name] = $field->chosenLabel($this->choosingResource(), $this->choosingStored(), $stored);
            }

            $label = $this->storedChoices[$field->name];

            if ($label !== null) {
                $options = [(int) $stored => $label] + $options;
            }
        }

        return $options;
    }

    /**
     * The public paths of a select field's choices (key => path), when the field files the record under a parent on
     * the public site; empty otherwise. Read with the choices (`relatedOptions()`), no query of its own.
     *
     * @return array<int, string>
     */
    public function relatedPaths(BelongsToSelect $field): array
    {
        return $this->relatedPaths[$field->name] ?? [];
    }

    /**
     * The foreign keys that file the record under a parent on the public site (its tree's, the `under()` one's),
     * for a resource with public pages; none otherwise. In memory.
     *
     * @return list<string>
     */
    public function addressParentKeys(): array
    {
        return $this->choosingResource()->hasPublicPages() ? app(ResourcePaths::class)->parentKeys($this->choosingResource(), $this->choosingResource()->newModel()) : [];
    }

    /**
     * Why a select `BelongsToSelect` field that follows the record's language offers nothing: no related record in
     * that language yet. The hint names the related resource and links to its form in that language for a user who
     * may create one; null while the field has choices, searches in a dialog, does not follow the language, or the
     * form is read-only. No query beyond the field's choices.
     *
     * @return array{text: string, url: string|null}|null
     */
    public function relatedEmptyHint(BelongsToSelect $field): ?array
    {
        if ($this->choosingReadOnly() || ! $field->followsLanguage($this->choosingResource()) || $this->relatedSearches($field) || $this->relatedOptions($field) !== []) {
            return null;
        }

        $related = app(Resources::class)->forModel($field->relatedModel($this->choosingResource()->newModel()));
        $language = $this->choosingLanguage();
        $url = $related !== null && $related->allows('create', $this->choosingUser()) ? $this->relatedUrl($related, 'create', ['locale' => $language->code]) : null;

        return [
            'text' => (string) __('hata::resources.belongs_to.empty_language', [
                'items' => $related?->pluralModelLabel() ?? $this->form->labelFor($field),
                'language' => $language->native,
            ]),
            'url' => $url,
        ];
    }

    /**
     * The display value of the record a `BelongsToSelect` field holds, for its closed dialog field: one query, none while
     * it holds nothing.
     */
    public function relatedLabel(BelongsToSelect $field): ?string
    {
        return $field->chosenLabel($this->choosingResource(), $this->choosingRecord(), $this->data[$field->name] ?? null);
    }

    /**
     * The address of a page of a related resource in the form's panel (the current one); null when the panel does not
     * list the resource (or it has no such page), so a link never leads out of the panel.
     *
     * @param  array<string, mixed>  $parameters
     */
    private function relatedUrl(Resource $related, string $page, array $parameters): ?string
    {
        $panel = app(CurrentPanel::class)->get();

        return $related->hasPage($page, $panel) ? $related->getUrl($page, $parameters, $panel) : null;
    }

    /**
     * Decides once, when the page opens, whether each `BelongsToSelect` field is a select or a search dialog: one query of
     * its choices each, kept for the first render of a select.
     */
    protected function decideRelatedModes(): void
    {
        foreach ($this->form->valueFields() as $field) {
            if ($field instanceof BelongsToSelect && ! $this->form->isFieldHidden($field, $this->choosingStored(), $this->formContext())) {
                $this->decideRelatedMode($field);
            }
        }
    }

    private function decideRelatedMode(BelongsToSelect $field): void
    {
        $options = $this->readOptions($field);
        $this->relatedSearch[$field->name] = count($options) > BelongsToSelect::SELECT_LIMIT;

        if (! $this->relatedSearch[$field->name]) {
            $this->relatedOptions[$field->name] = $options;
        }
    }

    /**
     * A select field's choices (one query), with their paths kept in `relatedPaths` for a field that files the record
     * under a parent on the public site.
     *
     * @return array<int, string>
     */
    private function readOptions(BelongsToSelect $field): array
    {
        if (! $this->isAddressParent($field)) {
            return $field->options($this->choosingResource(), $this->choosingRecord());
        }

        $paths = [];
        $options = $field->options($this->choosingResource(), $this->choosingRecord(), $paths);
        $this->relatedPaths[$field->name] = $paths;

        return $options;
    }

    private function isAddressParent(BelongsToSelect $field): bool
    {
        return in_array($field->name, $this->addressParentKeys(), true);
    }

    /**
     * The resource whose form holds the fields.
     */
    abstract protected function choosingResource(): Resource;

    /**
     * The saved record the form edits (its stored choice is offered when it can no longer be chosen); null on a new one.
     */
    abstract protected function choosingStored(): ?Model;

    /**
     * What the choices are read for: the saved record, or a new model in the chosen language, or null.
     */
    abstract protected function choosingRecord(): ?Model;

    abstract protected function choosingReadOnly(): bool;

    /**
     * The record's language (a related record in it may be created from the hint).
     */
    abstract protected function choosingLanguage(): Language;

    abstract protected function choosingUser(): HataUser;
}
