<?php

namespace Hata\Models;

use Hata\Security\SecurityEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something the site's security did, written by `SecurityLog`: what repeats is one row an hour with its `count`, what an
 * admin did a row of its own, with no `hour`. `ip` is empty for none, and an IPv6 visitor's /64 network.
 *
 * @property int $id
 * @property SecurityEventType $type
 * @property string $ip
 * @property Carbon|null $hour
 * @property int $count
 * @property int|null $user_id who did it; stays when the user is deleted
 * @property array<string, mixed>|null $data
 * @property Carbon $last_at
 */
#[Fillable(['type', 'ip', 'hour', 'count', 'user_id', 'data', 'last_at'])]
class SecurityEvent extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SecurityEventType::class,
            'hour' => 'datetime',
            'count' => 'integer',
            'user_id' => 'integer',
            'data' => 'array',
            'last_at' => 'datetime',
        ];
    }
}
