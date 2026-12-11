<?php

namespace Hata\Forms\Components\Relationships;

use Closure;
use Hata\Forms\Components\Concerns\HasPlaceholder;
use Hata\Forms\Components\Concerns\HasSearchableOptions;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Select;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Concerns\Translatable;
use Hata\Resources\Resource;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Search\ContainsTerm;
use Illuminate\Contracts\Database\Query\Expression as ExpressionContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo as BelongsToRelation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Grammar;
use InvalidArgumentException;

/**
 * A resource's field choosing the record its model belongs to (`Select::make('maker_id')->relationship('maker', 'name')`:
 * named by the foreign key it writes, given the model's `belongsTo` relation and the related attribute that names a
 * record): a native select of the related records ordered by that attribute, or, when there are more than
 * `SELECT_LIMIT` of them, a dialog that searches them. Nullable unless `required()`. The choices, the search and the
 * `exists` check all run through `modifyQueryUsing()` and the resource's `scopeFor()`, and a record never belongs to
 * itself. Trashed related records are never offered, but the `exists` check accepts the key the record already stores
 * even when that record is in the trash (only a new choice must be a live record).
 *
 * Translations: from a `Translatable` record to a `Translatable` model, Hata itself (not `scopeFor()`)
 * limits the choices, the search and `exists` to the record's language; the record may be an unsaved model with its
 * `locale` set (a new record's form), and without a record the site's default language applies. From a model without
 * translations to a `Translatable` one every language is offered, each label followed by its code (`Drill (EN)`). Made by `Select::relationship()`, never by a site directly: an internal class, so that a content type's
 * `Select` (fixed options) and this one never share code paths.
 *
 * Nothing here touches the database or reads the relation until the form renders or saves; the form checks once
 * that the field is named by the relation's foreign key (`ResourceForm`), reading the relation from a new model.
 *
 * @internal
 */
class BelongsToSelect extends Field
{
    use HasPlaceholder;
    use HasSearchableOptions;

    /**
     * The most records a select offers; with more the field searches them in a dialog.
     */
    public const int SELECT_LIMIT = 200;

    /**
     * The most records one search answers with.
     */
    public const int SEARCH_LIMIT = 20;

    /**
     * The model's relation the field sets.
     */
    public string $relation = '';

    /**
     * The related attribute that names a record in the choices (default `name`).
     */
    public string $titleAttribute = 'name';

    /**
     * @var (Closure(Builder<Model>, Model|null): mixed)|null
     */
    public ?Closure $modifyQuery = null;

    /**
     * The select as the choice of the model's `belongsTo` relation, carrying what was set on it (label, helper text,
     * placeholder, default, disabled, the dropdown's search, rules, side column).
     */
    public static function from(Select $select, string $relation, string $titleAttribute): static
    {
        $field = new static($select->name);

        foreach (get_object_vars($select) as $property => $value) {
            if ($property !== 'name' && property_exists($field, $property)) {
                $field->{$property} = $value;
            }
        }

        $field->relation = $relation;
        $field->titleAttribute = $titleAttribute;

        return $field;
    }

    /**
     * The model's relation and the related attribute that names a record.
     */
    public function relationship(string $name, string $titleAttribute = 'name'): static
    {
        $this->relation = $name;
        $this->titleAttribute = $titleAttribute;

        return $this;
    }

    /**
     * Narrows the related records that may be chosen: `fn (Builder $query, ?Model $record) => $query->where(...)`,
     * with the record being edited (null on the create page).
     *
     * @param  Closure(Builder<Model>, Model|null): mixed  $callback
     */
    public function modifyQueryUsing(Closure $callback): static
    {
        $this->modifyQuery = $callback;

        return $this;
    }

    /**
     * The name of the relation's foreign key on the model.
     *
     * @throws InvalidArgumentException when the model has no `belongsTo` relation of that name
     */
    public function attribute(Model $model): string
    {
        return $this->relationOf($model)->getForeignKeyName();
    }

    /**
     * The records that may be chosen, key => display value, ordered by the title attribute: one query of up to
     * `SELECT_LIMIT + 1` rows, so a result longer than `SELECT_LIMIT` means "too many for a select". Given an array as
     * `$paths`, the same query also reads each record's public `path` into it (key => path): the parents of a public
     * resource's records, whose paths the Address card puts in front of the slug.
     *
     * @param  array<int, string>|null  $paths
     * @return array<int, string>
     */
    public function options(Resource $resource, ?Model $record, ?array &$paths = null): array
    {
        [$query, $key] = $this->choosable($resource, $record);

        return $this->choices($query, $key, self::SELECT_LIMIT + 1, $this->labelsWithCode($resource), $paths);
    }

    /**
     * Up to `SEARCH_LIMIT` records that may be chosen and match the term, ignoring case: through the related model's
     * `search` scope when it is `Searchable`, else a `LIKE` on the title attribute. One query; `$paths` as in
     * `options()`.
     *
     * @param  array<int, string>|null  $paths
     * @return array<int, string>
     */
    public function search(Resource $resource, ?Model $record, string $term, ?array &$paths = null): array
    {
        [$query, $key] = $this->choosable($resource, $record);
        $term = trim($term);

        if ($term !== '') {
            if (in_array(Searchable::class, class_uses_recursive($query->getModel()), true)) {
                $query = $query->scopes(['search' => [$term]]);
            } else {
                $query->whereRaw(self::lowerLike($query->qualifyColumn($this->titleAttribute)), [ContainsTerm::pattern($term)]);
            }
        }

        return $this->choices($query, $key, self::SEARCH_LIMIT, $this->labelsWithCode($resource), $paths);
    }

    /**
     * The display value of the record with the key, if it may be chosen or is the one the record stores (in the trash
     * too, then marked "in the trash": `hata::resources.belongs_to.trashed`); one query (none for an empty key).
     */
    public function chosenLabel(Resource $resource, ?Model $record, mixed $key): ?string
    {
        $key = self::key($key);

        if ($key === null) {
            return null;
        }

        [$query, $ownerKey] = $this->choosable($resource, $record);

        $columns = [$query->qualifyColumn($this->titleAttribute).' as choice_label'];
        $withCode = $this->labelsWithCode($resource);

        if ($this->isStoredKey($record, $key)) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
            $related = $query->getModel();

            if (method_exists($related, 'getQualifiedDeletedAtColumn')) {
                $columns[] = $related->getQualifiedDeletedAtColumn().' as choice_deleted';
            }
        }

        if ($withCode) {
            $columns[] = $query->qualifyColumn('locale').' as choice_locale';
        }

        $row = $query->where($ownerKey, $key)->toBase()->select($columns)->first();

        if ($row === null || ! is_scalar($row->choice_label ?? null)) {
            return null;
        }

        $label = self::choiceLabel($row, $withCode);

        return ($row->choice_deleted ?? null) !== null ? (string) __('hata::resources.belongs_to.trashed', ['label' => $label]) : $label;
    }

    /**
     * Whether the field chooses records of a `Translatable` model for a `Translatable` resource: its choices then
     * follow the record's language.
     */
    public function followsLanguage(Resource $resource): bool
    {
        return $resource->isTranslatable() && self::isTranslatable($this->relationOf($resource->newModel())->getRelated());
    }

    /**
     * For a new translation of `$source` in `$locale`: the key of the translation, in that language, of the record
     * the source points at, when the new record may choose it (live, within `modifyQueryUsing()` and `scopeFor()`);
     * null when the source points at nothing, the related record has no such translation, or the field does not
     * follow the language. One query, none when the source holds nothing.
     */
    public function translationKeyFor(Resource $resource, Model $source, string $locale): ?int
    {
        $key = self::key($source->getAttribute($this->name));

        if ($key === null || ! $this->followsLanguage($resource)) {
            return null;
        }

        $relation = $this->relationOf($resource->newModel());
        $related = $relation->getRelated();
        [$query, $ownerKey] = $this->choosable($resource, $resource->newModel()->setAttribute('locale', $locale));

        $group = $related->newQueryWithoutScopes()
            ->select($related->qualifyColumn('translation_group'))
            ->where($related->qualifyColumn($relation->getOwnerKeyName()), $key);

        return self::key($query->whereIn($related->qualifyColumn('translation_group'), $group)->toBase()->value($ownerKey));
    }

    /**
     * Whether the record with the key may be chosen; one query (none for an empty key).
     */
    public function allows(Resource $resource, ?Model $record, mixed $key): bool
    {
        $key = self::key($key);

        if ($key === null) {
            return false;
        }

        [$query, $ownerKey] = $this->choosable($resource, $record);

        return $query->where($ownerKey, $key)->exists();
    }

    /**
     * The rule that the chosen key is a record that may be chosen (`validation.exists`).
     */
    public function existsRule(Resource $resource, ?Model $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($resource, $record): void {
            $key = self::key($value);

            // A value that is not a key is the `integer` rule's error; the key the record already stores stays valid.
            if ($key !== null && ! $this->isStoredKey($record, $key) && ! $this->allows($resource, $record, $value)) {
                $fail(__('validation.exists'));
            }
        };
    }

    /**
     * The related records that may be chosen for the record: through `modifyQueryUsing()` and the resource's `scopeFor()`,
     * never the record itself.
     *
     * @return Builder<Model>
     */
    public function query(Resource $resource, ?Model $record): Builder
    {
        return $this->choosable($resource, $record)[0];
    }

    protected function typeRules(): array
    {
        return ['integer'];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return self::key($formValue);
    }

    public function toForm(mixed $stored): mixed
    {
        $key = self::key($stored);

        return $key === null ? '' : (string) $key;
    }

    public function canBeNested(): bool
    {
        return false;
    }

    public function usableInThemeSettings(): bool
    {
        return false;
    }

    public function onlyInResources(): bool
    {
        return true;
    }

    public function view(): string
    {
        return 'hata::partials.admin.resources.fields.belongs-to';
    }

    /**
     * The query of the records that may be chosen and the qualified column the foreign key points at.
     *
     * @return array{Builder<Model>, string}
     */
    private function choosable(Resource $resource, ?Model $record): array
    {
        $relation = $this->relationOf($resource->newModel());
        $related = $relation->getRelated();
        $query = $related->newQuery();
        // The site's callbacks get null on a create form, also when a new record's language is passed.
        $saved = $record !== null && $record->exists ? $record : null;

        if ($this->modifyQuery !== null) {
            ($this->modifyQuery)($query, $saved);
        }

        $query = $resource->scopeFor($query, $saved);

        if ($saved !== null && $saved::class === $related::class) {
            $query->whereKeyNot($saved->getKey());
        }

        if ($resource->isTranslatable() && self::isTranslatable($related)) {
            $locale = $record?->getAttribute('locale');
            $query->where($related->qualifyColumn('locale'), is_string($locale) && $locale !== '' ? $locale : app(ContentLocales::class)->defaultCode());
        }

        return [$query, $related->qualifyColumn($relation->getOwnerKeyName())];
    }

    /**
     * Whether the labels carry the related record's language: a `Translatable` related model chosen from a model
     * without translations, which is offered every language.
     */
    private function labelsWithCode(Resource $resource): bool
    {
        return ! $resource->isTranslatable() && self::isTranslatable($this->relationOf($resource->newModel())->getRelated());
    }

    /**
     * Whether the key is the one the saved record stores (as loaded, before this save's changes).
     */
    private function isStoredKey(?Model $record, int $key): bool
    {
        return $record !== null && $record->exists && self::key($record->getOriginal($this->name)) === $key;
    }

    private static function isTranslatable(Model $model): bool
    {
        return in_array(Translatable::class, class_uses_recursive($model), true);
    }

    private static function choiceLabel(object $row, bool $withCode): string
    {
        $label = is_scalar($row->choice_label ?? null) ? (string) $row->choice_label : '';

        return $withCode && is_scalar($row->choice_locale ?? null) ? $label.' ('.mb_strtoupper((string) $row->choice_locale).')' : $label;
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array<int, string>|null  $paths
     * @return array<int, string>
     */
    private function choices(Builder $query, string $key, int $limit, bool $withCode = false, ?array &$paths = null): array
    {
        $display = $query->qualifyColumn($this->titleAttribute);
        $columns = [$key.' as choice_key', $display.' as choice_label'];

        if ($withCode) {
            $columns[] = $query->qualifyColumn('locale').' as choice_locale';
        }

        if ($paths !== null) {
            $columns[] = $query->qualifyColumn('path').' as choice_path';
        }

        // `select()`, not `get($columns)`: a scope that selects its own columns would keep them, without these.
        $rows = $query->toBase()
            ->select($columns)
            ->reorder()
            ->orderBy($display)
            ->orderBy($key)
            ->limit($limit)
            ->get();

        if ($paths !== null) {
            $paths = $rows->mapWithKeys(fn (object $row): array => [(int) $row->choice_key => is_string($row->choice_path ?? null) ? $row->choice_path : ''])->all();
        }

        return $rows->mapWithKeys(fn (object $row): array => [(int) $row->choice_key => self::choiceLabel($row, $withCode)])->all();
    }

    /**
     * The class of the records the field chooses from (the related model of the relation on `$model`).
     *
     * @return class-string<Model>
     *
     * @throws InvalidArgumentException when the model has no `belongsTo` relation of the field's name
     */
    public function relatedModel(Model $model): string
    {
        return $this->relationOf($model)->getRelated()::class;
    }

    /**
     * @return BelongsToRelation<Model, Model>
     *
     * @throws InvalidArgumentException when the model has no `belongsTo` relation of the field's name
     */
    private function relationOf(Model $model): BelongsToRelation
    {
        $relation = method_exists($model, $this->relation) ? $model->{$this->relation}() : null;

        if (! $relation instanceof BelongsToRelation) {
            throw new InvalidArgumentException('The model ['.$model::class."] has no belongsTo relation [{$this->relation}].");
        }

        return $relation;
    }

    /**
     * `lower(<column>) like ? escape '!'`, the column wrapped by the query's grammar: the term is a binding with its
     * wildcards escaped by `!` (SQLite has no default escape character).
     */
    private static function lowerLike(string $column): ExpressionContract
    {
        return new readonly class($column) implements ExpressionContract
        {
            public function __construct(private string $column) {}

            public function getValue(Grammar $grammar): string
            {
                return 'lower('.$grammar->wrap($this->column).") like ? escape '!'";
            }
        };
    }

    private static function key(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/\A[1-9][0-9]{0,18}\z/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }
}
