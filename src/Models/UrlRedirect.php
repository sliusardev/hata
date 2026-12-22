<?php

namespace Hata\Models;

use Hata\Database\Factories\UrlRedirectFactory;
use Hata\Models\Concerns\HasSearchIndex;
use Hata\Redirects\InvalidAddress;
use Hata\Redirects\NewAddress;
use Hata\Redirects\OldAddress;
use Hata\Redirects\RedirectGraph;
use Hata\Redirects\Redirects;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An old address of the site and the new one, looked up when a request would be answered 404 (`AnswerMisses`). Saving
 * one normalises its addresses and keeps every redirect one hop long (`RedirectGraph`); it throws `InvalidAddress` for a pair
 * that cannot work.
 *
 * @property int $id
 * @property string $source
 * @property string $source_hash
 * @property string $target
 * @property string|null $target_path_hash
 * @property int $status
 * @property bool $is_active
 * @property string|null $note
 * @property string|null $search_index
 * @property int $hits
 * @property Carbon|null $last_hit_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['source', 'target', 'status', 'is_active', 'note'])]
#[UseFactory(UrlRedirectFactory::class)]
class UrlRedirect extends Model
{
    /** @use HasFactory<UrlRedirectFactory> */
    use HasFactory;

    use HasSearchIndex;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 301, 'is_active' => true, 'hits' => 0];

    private ?RedirectGraph $graph = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'is_active' => 'boolean',
            'hits' => 'integer',
            'last_hit_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (UrlRedirect $redirect): void {
            if ($redirect->isDirty(['source', 'target', 'is_active']) || ! $redirect->exists) {
                $redirect->settle();
            }
        });

        static::saved(function (UrlRedirect $redirect): void {
            $redirect->graph?->storeMoved();
            $redirect->graph = null;
        });
    }

    /**
     * One at a time and all or nothing: two redirects saved at once could make a circle, and the ones that follow are stored with it.
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        return Redirects::alone(fn (): bool => parent::save($options));
    }

    /**
     * Normalises the addresses and settles where the redirect leads, with nothing stored yet.
     *
     * @throws InvalidAddress
     */
    public function settle(): void
    {
        $source = OldAddress::parse((string) $this->source);
        $target = NewAddress::parse((string) $this->target);
        $old = $target->asOld();

        $graph = new RedirectGraph([$source], $old === null ? [] : [$old], $this->exists ? $this->id : null);

        if ($graph->has($source)) {
            throw new InvalidAddress('repeated', 'source');
        }

        if (! $this->is_active) {
            $this->fill(['source' => $source->text(), 'target' => $target->text])->index();

            return;
        }

        $graph->add($this, $source, $target);
        $this->graph = $graph;
    }

    protected function searchIndexSource(): string
    {
        return $this->source."\n".$this->target."\n".$this->note;
    }

    /**
     * Fills the columns made from the addresses.
     */
    public function index(): static
    {
        $this->search_index = mb_strtolower($this->searchIndexSource());
        $this->source_hash = OldAddress::parse($this->source)->hash();
        $this->target_path_hash = NewAddress::parse($this->target)->asOld()?->pathHash();

        return $this;
    }

    /**
     * Where an address it answers is sent. The visitor's query goes along, unless it is what the redirect was found by or
     * the target has one.
     */
    public function targetFor(OldAddress $address): NewAddress
    {
        $target = NewAddress::parse($this->target);

        return $this->source_hash === $address->pathHash() ? $target->withQuery($address->query) : $target;
    }

    /**
     * Counts a visitor sent on, without touching `updated_at`.
     */
    public function countHit(): void
    {
        static::query()->toBase()->where('id', $this->id)->increment('hits', 1, ['last_hit_at' => now()]);
    }
}
