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
        return (int) $this->countedPayments()
            ->toBase()
            ->selectRaw('coalesce(sum(captured_amount - refunded_amount), 0) as paid')
            ->value('paid');
    }

    /**
     * The money received and the money held: what a "Pay" button need not ask for. Less than the total, there is
     * something to pay; whether the record is paid, `paidAmount()` alone says. Two queries.
     */
    public function coveredAmount(): int
    {
        return (int) $this->countedPayments()
            ->with('attempts:id,payment_id,state,amount,captured_amount,refunded_amount')
            ->get()
            ->sum(fn (Payment $payment): int => $payment->coveredAmount());
    }

    /**
     * Those in the record's currency, in production without the tests.
     *
     * @return MorphMany<Payment, $this>
     */
    private function countedPayments(): MorphMany
    {
        return $this->payments()
            ->where('currency', strtoupper($this->paymentCurrency()))
            ->when(app()->isProduction(), fn ($query) => $query->where('test', false));
    }
}
