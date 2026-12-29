<?php

namespace Hata\Payments;

use Hata\Models\Payment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * The payments of a `Payable` record. They outlive it: the history of the money stays.
 *
 * @phpstan-require-extends Model
 *
 * @phpstan-require-implements Payable
 */
trait HasPayments
{
    /**
     * @return MorphMany<Payment, $this>
     */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'subject');
    }

    /**
     * The money taken for the record in its currency, less refunds; what is only held does not count, nor in production
     * does a test. A query.
     */
    public function paidAmount(): int
    {
        return (int) $this->payments()
            ->where('currency', strtoupper($this->paymentCurrency()))
            ->when(app()->isProduction(), fn ($query) => $query->where('test', false))
            ->toBase()
            ->selectRaw('coalesce(sum(captured_amount - refunded_amount), 0) as paid')
            ->value('paid');
    }
}
