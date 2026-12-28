<?php

namespace Hata\Inbox\Relations;

use Hata\Models\InboxMessage;
use Hata\Resources\Concerns\Translatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The public forms' messages about a record; of a translatable record, about any of its translations, as they are
 * linked now and those in the trash too. For the list and the count of `RecordMessagesRelationManager`: it is not
 * eager-loaded.
 *
 * @template TDeclaringModel of Model
 *
 * @extends MorphMany<InboxMessage, TDeclaringModel>
 */
final class MessagesAbout extends MorphMany
{
    private const string TRANSLATIONS = 'hata_translations';

    /**
     * @template TRecord of Model
     *
     * @param  TRecord  $record
     * @return self<TRecord>
     */
    public static function record(Model $record): self
    {
        $message = new InboxMessage;

        return new self($message->newQuery(), $record, $message->qualifyColumn('subject_type'), $message->qualifyColumn('subject_id'), $record->getKeyName());
    }

    public function addConstraints(): void
    {
        $column = $this->groupColumn();
        $group = $column === null ? null : $this->parent->getAttribute($column);

        if (! self::$constraints || $group === null) {
            parent::addConstraints();

            return;
        }

        $this->getRelationQuery()
            ->where($this->morphType, $this->morphClass)
            ->whereIn($this->foreignKey, $this->translations()->where(self::TRANSLATIONS.'.'.$column, $group));
    }

    /**
     * @param  Builder<InboxMessage>  $query
     * @param  Builder<TDeclaringModel>  $parentQuery
     * @param  mixed  $columns
     * @return Builder<InboxMessage>
     */
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*']): Builder
    {
        $column = $this->groupColumn();

        if ($column === null) {
            return parent::getRelationExistenceQuery($query, $parentQuery, $columns);
        }

        return $query->select($columns)
            ->where($this->morphType, $this->morphClass)
            ->whereIn($this->foreignKey, $this->translations()->whereColumn(self::TRANSLATIONS.'.'.$column, $parentQuery->qualifyColumn($column)));
    }

    /**
     * The keys of the parent's table, under a name of its own: the parent may stand in the outer query.
     */
    private function translations(): QueryBuilder
    {
        return $this->parent->getConnection()->table($this->parent->getTable(), self::TRANSLATIONS)
            ->select(self::TRANSLATIONS.'.'.$this->parent->getKeyName());
    }

    private function groupColumn(): ?string
    {
        return in_array(Translatable::class, class_uses_recursive($this->parent), true) && method_exists($this->parent, 'translationGroupColumn')
            ? $this->parent->translationGroupColumn()
            : null;
    }
}
