<?php

namespace Hata\Actions\Resources;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\Field;
use Hata\Models\MediaUsage;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Support\Resources\SharedRows;
use Hata\Support\Resources\TranslationGroup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The language card's "Choose" for a translatable resource: makes `$other` the translation of `$record` in its own
 * language, as content's did.
 */
class LinkTranslation
{
    /**
     * Moves `$other` alone into the group of `$record` (its former translations stay linked to each other), giving it
     * the group's shared values (a JSON column that holds a shared field whole), their media usages and its search
     * index; `$record` and its group do not move. Linking is not an edit: no `updated_at` changes. Both records are
     * read again under a lock, the rows of both groups in id order, and the decision is taken from what the lock
     * shows. The model is told of both groups (`touchTranslationGroup()`: content's moves the joined anchor row's
     * date and deletes the one left empty).
     *
     * @throws AuthorizationException when the user may not edit either record
     * @throws ProtectedActionException when the resource keeps its groups (`fixed`, `allowsTranslationRegrouping()`), has no translations, `$other` is not a record of it, either
     *                                  is in the trash, they are already linked (`cannot_link`), or the group already
     *                                  has a record in `$other`'s language, a trashed one too (`taken`)
     */
    public function handle(HataUser $actor, Resource $resource, Model $record, Model $other): void
    {
        if (! $resource->allows('edit', $actor, $record) || ! $resource->allows('edit', $actor, $other)) {
            throw new AuthorizationException;
        }

        // rows the group shares would be lost to the record, though another resource shows them (`SharedRows`)
        if (! $resource->allowsTranslationRegrouping() || SharedRows::of($resource) !== []) {
            throw ProtectedActionException::because('hata::resources.translations.fixed');
        }

        if (! $resource->isTranslatable() || ! $record instanceof ($resource::getModel()) || ! $other instanceof ($resource::getModel())
            || ! $record->exists || ! $other->exists || self::trashed($record) || self::trashed($other)
            || $record->getAttribute(TranslationGroup::column($record)) === $other->getAttribute(TranslationGroup::column($other))) {
            throw ProtectedActionException::because('hata::resources.translations.cannot_link');
        }

        try {
            RecordTransaction::run($record, fn () => $this->link($resource, $record, $other));
        } catch (UniqueConstraintViolationException) {
            throw ProtectedActionException::because('hata::resources.translations.taken');
        }

        $record->unsetRelation('groupRecords');
        $other->unsetRelation('groupRecords');
    }

    private function link(Resource $resource, Model $record, Model $other): void
    {
        $column = TranslationGroup::column($record);
        $rows = $record->newQueryWithoutScopes()
            ->whereIn($column, [$record->getAttribute($column), $other->getAttribute($column)])
            ->orderBy($record->getKeyName())
            ->lockForUpdate()
            ->get();

        $mine = $rows->first(fn (Model $row): bool => $row->is($record));
        $theirs = $rows->first(fn (Model $row): bool => $row->is($other));

        // Either was linked, unlinked or trashed meanwhile.
        if ($mine === null || $theirs === null || self::trashed($mine) || self::trashed($theirs)
            || $mine->getAttribute($column) !== $record->getAttribute($column)
            || $theirs->getAttribute($column) !== $other->getAttribute($column)) {
            throw ProtectedActionException::because('hata::resources.translations.cannot_link');
        }

        $group = $mine->getAttribute($column);
        $left = $theirs->getAttribute($column);

        if ($rows->contains(fn (Model $row): bool => $row->getAttribute($column) === $group && $row->getAttribute('locale') === $theirs->getAttribute('locale'))) {
            throw ProtectedActionException::because('hata::resources.translations.taken');
        }

        $form = ResourceForm::for($resource);
        $shared = array_values(array_filter($form->valueFields(), fn (Field $field): bool => $field->isShared));
        $values = [$column => $group];

        foreach (ResourceForm::storageColumns($shared) as $attribute) {
            if (array_key_exists($attribute, $mine->getAttributes())) {
                $values[$attribute] = $mine->getAttributes()[$attribute];
            }
        }

        // Not through the model: linking is not an edit, so `updated_at` stays.
        $theirs->newQueryWithoutScopes()->whereKey($theirs->getKey())->toBase()->update($values);

        $theirs->setRawAttributes(array_merge($theirs->getAttributes(), $values), true);

        foreach ($shared as $field) {
            if ($field->holdsMedia()) {
                MediaUsage::sync($theirs, $field->name, $field->mediaIds(ResourceForm::recordValue($field, $theirs)));
            }
        }

        if (in_array(Searchable::class, class_uses_recursive($theirs), true) && method_exists($theirs, 'fillSearchIndex')
            && array_filter($shared, fn (Field $field): bool => $field->isSearchable) !== []) {
            $theirs->fillSearchIndex($form->searchTexts($theirs));
            $theirs->newQueryWithoutScopes()->whereKey($theirs->getKey())->toBase()->update(['search_index' => $theirs->getAttribute('search_index')]);
        }

        $other->setRawAttributes(array_merge($other->getAttributes(), $values), true);

        if (method_exists($theirs, 'touchTranslationGroup')) {
            $theirs->touchTranslationGroup($group);
            $theirs->touchTranslationGroup($left);
        }
    }

    private static function trashed(Model $model): bool
    {
        return method_exists($model, 'trashed') && $model->trashed();
    }
}
