<?php

namespace Hata\Models;

use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Payments\PaymentEventType;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * A line of a payment's history: what, how much, who, and the provider's code. No card, no key.
 *
 * @property int $id
 * @property int $payment_id
 * @property PaymentEventType $type
 * @property int|null $amount
 * @property string|null $code
 * @property int|null $user_id who asked for it; stays when the user is deleted
 * @property Carbon|null $created_at
 */
#[Unguarded]
class PaymentEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
            'type' => PaymentEventType::class,
            'amount' => 'integer',
            'user_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    /**
     * @return BelongsTo<Authenticatable&HataUser, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(Hata::userModel());
    }
}
