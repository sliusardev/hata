<?php

namespace Hata\Resources\Concerns;

use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Gives a resource's model a record per content language: its `locale` and group columns link the translations of one
 * record. The group column is `translation_group` (a ULID, `$table->translatable()` in the migration) unless the model
 * names another (`translationGroupColumn()`: content's `Entry` keeps `entry_group_id`, a key of its `entry_groups`
 * anchor rows). A record created without a group starts one of its own (`newTranslationGroup()`), and one created
 * without a language (a seeder, an import, a single-language site) gets the site's default content language. A
 * trashed translation still holds its language: the unique index counts it. The engine tells the model when a group
 * gained or lost a record (`touchTranslationGroup()`, nothing by default).
 *
 * @phpstan-require-extends Model
 */
trait Translatable
{
    public static function bootTranslatable(): void
    {
        static::creating(function (Model $record): void {
            /** @var Model&self $record */
            $column = $record->translationGroupColumn();

            if (blank($record->getAttribute($column))) {
                $record->setAttribute($column, $record->newTranslationGroup());
            }

            if (blank($record->getAttribute('locale'))) {
                $record->setAttribute('locale', app(ContentLocales::class)->defaultCode());
            }
        });
    }

    /**
     * The column that links the translations of one record (the same value on each).
     */
    public function translationGroupColumn(): string
    {
        return 'translation_group';
    }

    /**
     * A new group for a record that starts one of its own (created without one, or unlinked from its translations):
     * a ULID by default. Called inside the caller's transaction, so a model whose groups are rows of their own may
     * insert one here.
     */
    public function newTranslationGroup(): string|int
    {
        return (string) Str::ulid();
    }

    /**
     * Told when a group gained or lost a record (linked, unlinked, a new translation joined it), inside the change's
     * transaction: nothing by default. Content's `Entry` moves its anchor row's `updated_at` (the sitemap's
     * Last-Modified), or deletes the row when no record is left in it.
     */
    public function touchTranslationGroup(string|int $group): void {}

    /**
     * @param  Builder<static>  $query
     */
    public function scopeInLocale(Builder $query, string $locale): void
    {
        $query->where($this->qualifyColumn('locale'), $locale);
    }

    /**
     * Every record of the group, this one included (trashed ones left out when the model uses `SoftDeletes`):
     * eager-loaded by a list, so `translations()` costs no query per record.
     *
     * @return HasMany<static, $this>
     */
    public function groupRecords(): HasMany
    {
        $column = $this->translationGroupColumn();

        return $this->hasMany(static::class, $column, $column);
    }

    /**
     * The record's other translations, from `groupRecords` (one query the first time when it was not eager-loaded).
     *
     * @return Collection<int, static>
     */
    public function translations(): Collection
    {
        /** @var Collection<int, static> $records */
        $records = $this->getRelationValue('groupRecords');

        return $records->reject(fn (Model $record): bool => $record->getKey() === $this->getKey())->values();
    }

    /**
     * The record's translation in the language, if the group has one (this record when it is in that language).
     */
    public function translationIn(string $locale): ?static
    {
        if ($this->getAttribute('locale') === $locale) {
            return $this;
        }

        return $this->translations()->first(fn (Model $record): bool => $record->getAttribute('locale') === $locale);
    }
}
