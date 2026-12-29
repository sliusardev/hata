<?php

namespace Hata\Models;

use Carbon\CarbonInterface;
use Hata\Database\Factories\PaymentFactory;
use Hata\Payments\AttemptState;
use Hata\Payments\Payable;
use Hata\Payments\PaymentFlag;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentOperation;
use Hata\Payments\PaymentState;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;

/**
 * What is owed for a record (`subject`, a `Payable`; none for a payment made by hand), and what came of it. Written by
 * `Hata\Payments\Cashier` alone. The sums are integers in minor units; the gateway, the mode and the currency never
 * change.
 *
 * @property int $id
 * @property string $token in the address of its page
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string $locale
 * @property int $gateway_id
 * @property PaymentMode $mode
 * @property PaymentState $state
 * @property int $amount
 * @property string $currency
 * @property int $captured_amount all the money taken, before refunds
 * @property int $refunded_amount
 * @property string $description
 * @property bool $test
 * @property PaymentFlag|null $flag
 * @property PaymentOperation|null $operation what the provider was asked to do and has not confirmed yet
 * @property int|null $operation_amount
 * @property int|null $operation_attempt_id
 * @property Carbon|null $operation_at
 * @property Carbon|null $held_until
 * @property Carbon|null $warned_at
 * @property CarbonInterface|null $paid_at
 * @property Carbon|null $checked_at when its provider was last asked
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentGateway $gateway
 * @property-read Collection<int, PaymentAttempt> $attempts
 * @property-read Collection<int, PaymentEvent> $events
 */
#[Unguarded]
#[UseFactory(PaymentFactory::class)]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['state' => 'pending', 'captured_amount' => 0, 'refunded_amount' => 0, 'test' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'gateway_id' => 'integer',
            'mode' => PaymentMode::class,
            'state' => PaymentState::class,
            'amount' => 'integer',
            'captured_amount' => 'integer',
            'refunded_amount' => 'integer',
            'test' => 'boolean',
            'flag' => PaymentFlag::class,
            'operation' => PaymentOperation::class,
            'operation_amount' => 'integer',
            'operation_attempt_id' => 'integer',
            'operation_at' => 'datetime',
            'held_until' => 'datetime',
            'warned_at' => 'datetime',
            'paid_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The record it is for; null when there is none, it is deleted or in the trash, or its package is gone. A query.
     */
    public function payable(): (Model&Payable)|null
    {
        if ($this->subject_type === null) {
            return null;
        }

        $class = Relation::getMorphedModel($this->subject_type) ?? $this->subject_type;

        if (! is_subclass_of($class, Model::class) || ! is_subclass_of($class, Payable::class)) {
            return null;
        }

        $record = $class::query()->withoutGlobalScopes()->find($this->subject_id);

        return $record instanceof Payable && ! (method_exists($record, 'trashed') && $record->trashed()) ? $record : null;
    }

    /**
     * @return BelongsTo<PaymentGateway, $this>
     */
    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'gateway_id');
    }

    /**
     * @return HasMany<PaymentAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class, 'payment_id');
    }

    /**
     * @return HasMany<PaymentEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class, 'payment_id');
    }

    /**
     * The payment of a page's address. Compared again here: some databases do not tell letters by their case.
     */
    public static function findByToken(string $token): ?self
    {
        $payment = self::query()->where('token', $token)->first();

        return $payment?->token === $token ? $payment : null;
    }

    /**
     * Whether the buyer may pay it now: it is pending and no money of it is taken, held or in question.
     */
    public function isOpen(): bool
    {
        return $this->state === PaymentState::Pending
            && $this->flag === null
            && ! $this->attempts->contains(fn (PaymentAttempt $attempt): bool => $attempt->holdsMoney());
    }

    /**
     * Whether what is in it is real money: a test is not, in production. `HasPayments` asks the same in SQL.
     */
    public function countsAsMoney(): bool
    {
        return ! $this->test || ! app()->isProduction();
    }

    /**
     * The money of the buyer in it, kept or held: what need not be asked for again.
     */
    public function coveredAmount(): int
    {
        return (int) $this->attempts->sum(fn (PaymentAttempt $attempt): int => $attempt->state === AttemptState::Held ? $attempt->amount : $attempt->refundable());
    }

    /**
     * The most one refund may give back. A refund goes to one attempt, so of money that came twice this is one of the two.
     */
    public function refundable(): int
    {
        return (int) $this->attempts->max(fn (PaymentAttempt $attempt): int => $attempt->refundable());
    }
}
