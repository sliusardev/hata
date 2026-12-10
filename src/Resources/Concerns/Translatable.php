<?php

namespace Hata\Resources\Concerns;

use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Gives a resource's model a record per content language: its `locale` and `translation_group` columns
 * (`$table->translatable()` in the migration) link the translations of one record, as `entry_groups` does for
 * content. A record created without a group starts one of its own, and one created without a language (a seeder,
 * an import, a single-language site) gets the site's default content language. A trashed translation still holds its
 * language: the unique index counts it.
 *
 * @phpstan-require-extends Model
 */
trait Translatable
{
    public static function bootTranslatable(): void
    {
        static::creating(function (Model $record): void {
            if (blank($record->getAttribute('translation_group'))) {
                $record->setAttribute('translation_group', (string) Str::ulid());
            }

            if (blank($record->getAttribute('locale'))) {
                $record->setAttribute('locale', app(ContentLocales::class)->defaultCode());
            }
        });
    }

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
        return $this->hasMany(static::class, 'translation_group', 'translation_group');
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
