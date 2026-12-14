<?php

namespace Hata\Resources\Concerns;

use Carbon\CarbonInterface;
use Hata\Enums\EntryState;
use Hata\Enums\EntryStatus;
use Hata\Support\Content\PublicationStates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Gives a resource's model publishing as content has it: its `status` (`EntryStatus`: draft or published) and
 * `published_at` columns (`$table->publishable()` in the migration) give a record's `state()`, draft, scheduled or
 * published, from the one definition content uses (`PublicationStates`).
 *
 * @phpstan-require-extends Model
 */
trait Publishable
{
    /**
     * Whether each model class uses `SoftDeletes`, read once per class (`isPublic()` runs per record on public pages).
     *
     * @var array<class-string, bool>
     */
    private static array $publishableTrashes = [];

    public function initializePublishable(): void
    {
        $this->mergeCasts([
            'status' => EntryStatus::class,
            'published_at' => 'datetime',
        ]);
    }

    public function state(): EntryState
    {
        $status = $this->getAttribute('status');
        $date = $this->getAttribute('published_at');

        return PublicationStates::of($status instanceof EntryStatus ? $status : null, $date instanceof CarbonInterface ? $date : null);
    }

    /**
     * Published, with a date that has come, and not trashed (the `SoftDeletes` scope, when the model uses it).
     */
    public function isPublic(): bool
    {
        if ((self::$publishableTrashes[static::class] ??= in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) && $this->trashed()) {
            return false;
        }

        return $this->state() === EntryState::Published;
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeInState(Builder $query, EntryState $state): void
    {
        PublicationStates::apply($query, $state, $this->getTable());
    }

    /**
     * Published, with a date that has come, and not trashed.
     *
     * @param  Builder<static>  $query
     */
    public function scopePublic(Builder $query): void
    {
        $this->scopeInState($query, EntryState::Published);
    }
}
