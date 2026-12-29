<?php

namespace Hata\Models;

use Carbon\CarbonInterface;
use Hata\Payments\AttemptState;
use Hata\Payments\NextStep;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentOperation;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One try to pay at a provider. It keeps its own amount, which the provider's word is checked against. Written by
 * `Hata\Payments\Cashier` alone; a provider reads it.
 *
 * @property int $id
 * @property int $payment_id
 * @property string $reference ours, which the provider's notices name
 * @property string|null $external_id the provider's
 * @property AttemptState $state
 * @property int $amount
 * @property int $captured_amount
 * @property int $refunded_amount
 * @property int|null $charged_amount what the buyer paid, where the provider adds a tax on top
 * @property bool $test
 * @property array<string, mixed>|null $data the provider's own references (`readData()`)
 * @property array<string, mixed>|null $next_step where the buyer goes (`nextStep()`); none until the provider answered
 * @property Carbon|null $expires_at
 * @property Carbon|null $returned_at
 * @property CarbonInterface|null $provider_updated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Payment $payment
 */
#[Unguarded]
#[Hidden(['data', 'next_step'])]
class PaymentAttempt extends Model
{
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
            'payment_id' => 'integer',
            'state' => AttemptState::class,
            'amount' => 'integer',
            'captured_amount' => 'integer',
            'refunded_amount' => 'integer',
            'charged_amount' => 'integer',
            'test' => 'boolean',
            'data' => 'encrypted:array',
            'next_step' => 'encrypted:array',
            'expires_at' => 'datetime',
            'returned_at' => 'datetime',
            'provider_updated_at' => 'datetime',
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
     * The provider's own references, empty when there are none.
     *
     * @return array<string, mixed>
     *
     * @throws DecryptException when they were stored under another `APP_KEY`
     */
    public function readData(): array
    {
        return $this->data ?? [];
    }

    /**
     * Adds to the provider's references, or replaces the ones that cannot be read any more.
     *
     * @param  array<string, mixed>  $data
     */
    public function mergeData(array $data): static
    {
        try {
            $stored = $this->readData();
        } catch (DecryptException) {
            $stored = [];
            // a save compares the new value with the old one, which would try to read it again
            $this->original['data'] = null;
        }

        $this->data = [...$stored, ...$data];

        return $this;
    }

    /**
     * Where the buyer goes; null when the provider has not answered, or it was stored under another `APP_KEY`.
     */
    public function nextStep(): ?NextStep
    {
        try {
            return NextStep::fromArray($this->next_step ?? []);
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * Whether the provider has not answered yet where the buyer goes.
     */
    public function isUnopened(): bool
    {
        return $this->getRawOriginal('next_step') === null;
    }

    /**
     * Whether the buyer may still pay with it, with a minute to do so.
     */
    public function isLive(): bool
    {
        return $this->state === AttemptState::Pending && ($this->expires_at === null || $this->expires_at->isAfter(now()->addMinute()));
    }

    /**
     * Whether money of the buyer is held or kept in it.
     */
    public function holdsMoney(): bool
    {
        return $this->state === AttemptState::Held || $this->refundable() > 0;
    }

    /**
     * Whether money that a provider says went back was taken before: a charge takes it at once, a hold only when
     * captured.
     */
    public function wasTaken(): bool
    {
        return $this->state === AttemptState::Paid || $this->payment->mode === PaymentMode::Charge;
    }

    /**
     * Whether a refund of it was asked for and is not confirmed, as stored now.
     */
    public function awaitsRefund(): bool
    {
        return Payment::query()->whereKey($this->payment_id)
            ->where('operation', PaymentOperation::Refund)->where('operation_attempt_id', $this->id)->exists();
    }

    public function refundable(): int
    {
        return max(0, $this->captured_amount - $this->refunded_amount);
    }
}
