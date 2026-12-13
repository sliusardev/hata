<?php

namespace Hata\Models;

use Hata\Database\Factories\EntryGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * One translation set: the anchor row of the records of a piece of content in each language (`Entry::$entry_group_id`,
 * made by `Entry::newTranslationGroup()`), which block placements, the home page and menu links point at. The values
 * of the type's shared fields are on each record (`entries.shared`); its `updated_at` moves when the set changes
 * (`Entry::touchTranslationGroup()`).
 *
 * @property int $id
 * @property string $type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['type'])]
#[UseFactory(EntryGroupFactory::class)]
class EntryGroup extends Model
{
    /** @use HasFactory<EntryGroupFactory> */
    use HasFactory;

    /**
     * The languages a group holds a record in, the trash included (the unique index counts both): the one answer
     * to "is this language taken" for creating, linking and moving a record.
     *
     * @return list<string>
     */
    public static function takenLocales(int $groupId): array
    {
        return array_values(Entry::withTrashed()->where('entry_group_id', $groupId)->pluck('locale')->all());
    }

    /**
     * The group's record in a language, trashed or not.
     */
    public static function recordIn(int $groupId, string $locale): ?Entry
    {
        return Entry::withTrashed()->where('entry_group_id', $groupId)->where('locale', $locale)->first();
    }

    /**
     * Deletes those of the groups that have no record left (trashed ones counted), with a block's placement (also a
     * foreign key cascade, kept explicit for a host whose SQLite runs without them). For the caller's transaction,
     * after it took records out of the groups: the one place a group ends.
     *
     * @param  list<int>  $groupIds
     */
    public static function deleteEmptied(array $groupIds): void
    {
        $emptied = self::query()
            ->whereKey($groupIds)
            ->whereDoesntHave('entries', fn (Builder $query) => $query->withTrashed())
            ->pluck('id')
            ->all();

        if ($emptied === []) {
            return;
        }

        // the table is new in v0.7.0: a site that updated the package but has not migrated yet still purges its trash
        if (Schema::hasTable((new BlockPlacement)->getTable())) {
            BlockPlacement::query()->whereIn('entry_group_id', $emptied)->delete();
        }

        self::query()->whereKey($emptied)->delete();
    }

    /**
     * @return HasMany<Entry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    /**
     * Where a block group is drawn; groups of other types have none.
     *
     * @return HasOne<BlockPlacement, $this>
     */
    public function placement(): HasOne
    {
        return $this->hasOne(BlockPlacement::class);
    }
}
