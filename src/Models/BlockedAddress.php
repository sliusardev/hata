<?php

namespace Hata\Models;

use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Security\Network;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * An address or a network the site refuses. Written only through `Hata\Security\Blocklist`, which tells the requests.
 *
 * @property int $id
 * @property string $network as `Network` writes it: `203.0.113.7/32`
 * @property string|null $reason
 * @property Carbon|null $until null: for good
 * @property int|null $user_id who blocked it; stays when the user is deleted
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['network', 'reason', 'until', 'user_id'])]
class BlockedAddress extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['until' => 'datetime', 'user_id' => 'integer'];
    }

    /**
     * The blocks that have not ended.
     *
     * @return Builder<BlockedAddress>
     */
    public static function active(): Builder
    {
        return self::query()->where(fn (Builder $query) => $query->whereNull('until')->orWhere('until', '>', now()));
    }

    /**
     * @return BelongsTo<Authenticatable&HataUser, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(Hata::userModel());
    }

    /**
     * As a person reads it: a single address without its `/32`.
     */
    public function label(): string
    {
        return Network::parse($this->network)?->label() ?? $this->network;
    }
}
