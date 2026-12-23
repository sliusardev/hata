<?php

namespace Hata\Models;

use Hata\Contracts\HataUser;
use Hata\Contracts\UsesMedia;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $media_id
 * @property string $usable_type
 * @property int $usable_id
 * @property string $field
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['media_id', 'usable_type', 'usable_id', 'field'])]
class MediaUsage extends Model
{
    /**
     * How many of a file's usages are named; the rest are counted.
     */
    public const int SHOWN = 20;

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * The model that uses the file, trashed ones included (a record in the trash still holds its files and must be
     * told when one is deleted). Models without soft deletes are loaded as before.
     *
     * @return MorphTo<Model, $this>
     */
    public function usable(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    /**
     * The first usages of a file (SHOWN), their models loaded together: one query for the usages and one per kind of
     * model, a content record without its body. A model that is gone, or a kind that names nothing, asks nothing later.
     *
     * @return Collection<int, self>
     */
    public static function shownFor(int $mediaId): Collection
    {
        $usages = self::query()->where('media_id', $mediaId)->orderBy('id')->limit(self::SHOWN)->get();

        $usages->filter(fn (self $usage): bool => $usage->usableClass() !== null)->load(['usable' => function (MorphTo $usable): void {
            $usable->constrain([Entry::class => fn (Builder $entries) => $entries->select(Entry::LIST_COLUMNS)]);
        }]);

        return $usages;
    }

    /**
     * Make the given media ids the only ones used by the model's field (those of files that exist: one query when
     * there are new ones).
     *
     * @param  array<int, int>  $mediaIds
     */
    public static function sync(Model $usable, string $field, array $mediaIds): void
    {
        $mediaIds = array_values(array_unique($mediaIds));

        $scope = static::query()
            ->where('usable_type', $usable->getMorphClass())
            ->where('usable_id', $usable->getKey())
            ->where('field', $field);

        (clone $scope)->whereNotIn('media_id', $mediaIds)->delete();

        $existing = (clone $scope)->pluck('media_id')->all();
        $new = array_values(array_diff($mediaIds, $existing));

        // a file deleted meanwhile, or an id rich text still names (an image whose file is gone), is not a usage:
        // one query, only when there is something new to record
        if ($new !== []) {
            $new = array_values(array_intersect($new, Media::query()->whereKey($new)->pluck('id')->all()));
        }

        foreach ($new as $mediaId) {
            static::query()->create([
                'media_id' => $mediaId,
                'usable_type' => $usable->getMorphClass(),
                'usable_id' => $usable->getKey(),
                'field' => $field,
            ]);
        }
    }

    /**
     * Forgets every usage of a model that is deleted for good (one query).
     */
    public static function forgetUsable(Model $usable): void
    {
        static::query()
            ->where('usable_type', $usable->getMorphClass())
            ->where('usable_id', $usable->getKey())
            ->delete();
    }

    /**
     * What the usable calls this place; "Type #id" when it does not name itself or no longer exists.
     */
    public function label(): string
    {
        $usable = $this->usesMedia();

        return $usable?->mediaUsageLabel($this->field) ?? __('hata::media.details.usage_item', [
            'type' => class_basename(Relation::getMorphedModel($this->usable_type) ?? $this->usable_type),
            'id' => $this->usable_id,
        ]);
    }

    /**
     * Where the viewer can open the place, or null.
     */
    public function url(?HataUser $viewer): ?string
    {
        return $this->usesMedia()?->mediaUsageUrl($this->field, $viewer);
    }

    /**
     * Tell every usable that implements UsesMedia to drop its reference to these files.
     * Call before the media rows are deleted, in their transaction: the usage rows cascade away with them. Each
     * usable is read again under a row lock first (one query per usage), so a save that committed since is not
     * undone and a later one waits; in one order, by type and key, so two deletes do not deadlock.
     *
     * @param  iterable<Media>  $media
     */
    public static function forgetAll(iterable $media): void
    {
        $ids = [];

        foreach ($media as $item) {
            $ids[] = $item->id;
        }

        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (static::query()->whereIn('media_id', $chunk)->orderBy('usable_type')->orderBy('usable_id')->orderBy('id')->get() as $usage) {
                $usable = $usage->usesMedia();
                $usable = $usable?->newQueryWithoutScopes()->whereKey($usable->getKey())->lockForUpdate()->first();

                if ($usable instanceof UsesMedia) {
                    $usable->forgetMedia($usage->field, $usage->media_id);
                }
            }
        }
    }

    /**
     * The usable model when it exists and implements UsesMedia.
     */
    private function usesMedia(): (Model&UsesMedia)|null
    {
        $usable = $this->usableClass() === null ? null : $this->usable;

        return $usable instanceof UsesMedia ? $usable : null;
    }

    /**
     * The usable's class when it implements UsesMedia. An unknown morph type is not an error here.
     *
     * @return class-string<Model&UsesMedia>|null
     */
    private function usableClass(): ?string
    {
        $class = Relation::getMorphedModel($this->usable_type) ?? $this->usable_type;

        return is_a($class, UsesMedia::class, true) && is_a($class, Model::class, true) ? $class : null;
    }
}
