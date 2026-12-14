<?php

namespace Hata\Forms\Components;

use Hata\Content\ContentType;
use Hata\Enums\EntryStatus;
use Hata\Forms\FormPlace;
use Hata\Models\Entry;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\EntryPaths;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The terms of one taxonomy a content record is filed under (`Terms::make('categories')`, named `terms_<taxonomy>`):
 * a tree taxonomy is a list of checkboxes, a flat one chips with an input that adds a typed name as a new term. Its
 * state is `['ids' => list<string>, 'new' => list<string>]`; the record's terms are read once for every taxonomy (the
 * `terms` relation). It is no attribute: `SaveRecord` saves it after the record, inside the save's transaction
 * (`saveRelationship()`), as a relationship `CheckboxList`. A content type's form only (`FormPlace::Resource` over
 * `entries`); `ContentType::form()` puts one per taxonomy of the type in the side column.
 */
class Terms extends Field
{
    /**
     * The most terms a flat taxonomy's input offers as you type, and a new record may make at once.
     */
    public const int MAX_NEW = 20;

    /**
     * The most terms of a tree taxonomy the form lists.
     */
    public const int OPTIONS_LIMIT = 300;

    /**
     * The taxonomy's key.
     */
    public string $taxonomy = '';

    /**
     * The field of a taxonomy (its `ContentType` or key), named `terms_<key>`, labelled with its plural label.
     */
    public static function make(ContentType|string $taxonomy): static
    {
        $type = $taxonomy instanceof ContentType ? $taxonomy : app(ContentTypes::class)->get($taxonomy);
        $field = new static('terms_'.$type->key());
        $field->taxonomy = $type->key();
        $field->labelKey = "{$type->translationGroup('content')}.types.{$type->key()}.plural";

        return $field;
    }

    public function taxonomy(): ContentType
    {
        return app(ContentTypes::class)->get($this->taxonomy);
    }

    public function problemIn(FormPlace $place): ?string
    {
        return $place === FormPlace::Resource ? parent::problemIn($place) : "is a taxonomy's terms (Terms): only a content type's form holds one. Remove the field.";
    }

    public function canBeShared(): bool
    {
        return false;
    }

    /**
     * The ids of the record's live terms of the taxonomy (the `terms` relation, loaded once for every taxonomy).
     *
     * @return list<int>
     */
    public function idsOf(Model $record): array
    {
        if (! $record->relationLoaded('terms')) {
            $record->load(['terms' => fn ($query) => $query->select(['entries.id', 'entries.type', 'entries.title'])]);
        }

        $ids = [];

        foreach ($record->getRelation('terms') as $term) {
            if ($term->getAttribute('type') === $this->taxonomy) {
                $ids[] = (int) $term->getKey();
            }
        }

        return $ids;
    }

    /**
     * For a record in another language (a new translation, a language move): the translations there of its terms.
     *
     * @param  list<int|string>  $ids
     * @return array{ids: list<string>, new: list<string>}
     */
    public function stateIn(array $ids, string $locale): array
    {
        return ['ids' => array_map(strval(...), Entry::translationIds($ids, $locale)), 'new' => []];
    }

    /**
     * @return array{ids: list<string>, new: list<string>}
     */
    public function toForm(mixed $stored): array
    {
        $ids = is_array($stored) ? $stored : [];

        return ['ids' => array_values(array_map(strval(...), array_filter($ids, is_scalar(...)))), 'new' => []];
    }

    public function toStorage(mixed $formValue): mixed
    {
        return $formValue;
    }

    /**
     * The live terms of the taxonomy in the language, in tree order (`depth` for the indent), up to `OPTIONS_LIMIT`,
     * with any chosen one beyond it: one query, two when a chosen term lies beyond the limit.
     *
     * @param  list<string>  $chosen
     * @return list<array{id: int, title: string, depth: int}>
     */
    public function options(string $locale, array $chosen = []): array
    {
        $terms = Entry::query()
            ->ofType($this->taxonomy)
            ->where('locale', $locale)
            ->orderByRaw("replace(path, '/', ' ') asc")
            ->limit(self::OPTIONS_LIMIT)
            ->get(['id', 'type', 'title', 'path']);
        $missing = array_diff(array_map(intval(...), $chosen), $terms->modelKeys());

        if ($terms->count() === self::OPTIONS_LIMIT && $missing !== []) {
            $terms = $terms->concat(Entry::query()->ofType($this->taxonomy)->whereKey($missing)->get(['id', 'type', 'title', 'path']));
        }

        return array_values($terms->map(fn (Entry $term): array => ['id' => (int) $term->id, 'title' => (string) $term->title, 'depth' => $term->depth()])->all());
    }

    /**
     * The value's shape: the ids, and the new names (a flat taxonomy's).
     *
     * @return array<string, list<mixed>>
     */
    public function rulesAt(string $attribute): array
    {
        return [
            $attribute => ['nullable', 'array'],
            "{$attribute}.ids" => ['nullable', 'array'],
            "{$attribute}.ids.*" => ['integer'],
            "{$attribute}.new" => ['nullable', 'array', 'max:'.self::MAX_NEW],
            "{$attribute}.new.*" => ['string', 'max:255'],
        ];
    }

    /**
     * Files the saved record under the chosen terms of the taxonomy, inside the save's transaction: each id must be a
     * live term of the taxonomy in the record's language (else a `data.<name>` error), each new name (a flat
     * taxonomy's, by a user who may create its terms; others are ignored) becomes the term of that name in the
     * language, made published when there is none. Only this taxonomy's links change; a link to a term in the trash
     * stays, so restoring the term brings the record back under it. A change moves the record's `updated_at`.
     *
     * @throws ValidationException
     */
    public function saveRelationship(Model $record, mixed $state, bool $isNew, ?FormContext $context = null): void
    {
        if (! $record instanceof Entry) {
            throw new InvalidArgumentException("The terms field [{$this->name}] files content records (".Entry::class.'), not ['.$record::class.'].');
        }

        $state = is_array($state) ? $state : [];
        $wanted = array_values(array_unique(array_map(intval(...), array_filter((array) ($state['ids'] ?? []), is_numeric(...)))));
        $locale = (string) $record->locale;

        if ($wanted !== [] && Entry::query()->ofType($this->taxonomy)->where('locale', $locale)->whereKey($wanted)->count() !== count($wanted)) {
            throw ValidationException::withMessages(['data.'.$this->name => __('hata::content.entry.terms_invalid')]);
        }

        $taxonomy = $this->taxonomy();
        $actor = $context?->actor;

        if (! $taxonomy->hierarchical() && $actor !== null && Gate::forUser($actor)->allows('create', [Entry::class, $this->taxonomy])) {
            foreach (array_filter((array) ($state['new'] ?? []), is_string(...)) as $name) {
                if (trim($name) !== '') {
                    $wanted[] = $this->termNamed($taxonomy, $locale, trim($name))->id;
                }
            }
        }

        $wanted = array_values(array_unique($wanted));
        $live = $isNew ? [] : array_map(intval(...), $record->terms()->where('entries.type', $this->taxonomy)->pluck('entries.id')->all());
        $detach = array_values(array_diff($live, $wanted));
        $attach = array_values(array_diff($wanted, $live));

        if ($detach !== []) {
            $record->terms()->detach($detach);
        }

        if ($attach !== []) {
            $record->terms()->attach($attach);
        }

        $record->unsetRelation('terms');

        // filing changes the record's term pages and the sitemap, so `updated_at` moves even when nothing else did
        if (! $isNew && ($detach !== [] || $attach !== [])) {
            $record->touch();
        }
    }

    public function view(): string
    {
        return 'terms';
    }

    /**
     * The live term of the taxonomy with that name in the language (whatever the case), else a new one: published,
     * in a group of its own, with a free slug.
     */
    private function termNamed(ContentType $taxonomy, string $locale, string $name): Entry
    {
        $wanted = mb_strtolower($name);

        $existing = Entry::query()
            ->ofType($taxonomy->key())
            ->where('locale', $locale)
            ->search($name)
            ->get()
            ->first(fn (Entry $term): bool => mb_strtolower((string) $term->title) === $wanted);

        if ($existing !== null) {
            return $existing;
        }

        $paths = app(EntryPaths::class);
        $slug = $paths->suggest($taxonomy, $locale, null, $name);
        $slug = $slug !== '' ? $slug : $paths->suggest($taxonomy, $locale, null, $taxonomy->key());

        $term = new Entry;
        $term->forceFill([
            'type' => $taxonomy->key(),
            'locale' => $locale,
            'title' => mb_substr($name, 0, 255),
            'slug' => $slug,
            'path' => $paths->pathFor($taxonomy, null, $slug),
            'status' => EntryStatus::Published,
            'published_at' => now(),
        ])->save();

        return $term;
    }
}
