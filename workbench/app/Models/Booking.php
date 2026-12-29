<?php

namespace App\Models;

use Hata\Payments\HasPayments;
use Hata\Payments\Payable;
use Hata\Payments\PaymentLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The workbench host's booking: a record that is paid for online.
 *
 * @property int $id
 * @property string $title
 * @property int $total in minor units
 * @property string $currency
 */
class Booking extends Model implements Payable
{
    use HasPayments;
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $attributes = ['currency' => 'UAH'];

    public function paymentAmount(): int
    {
        return $this->total;
    }

    public function paymentCurrency(): string
    {
        return $this->currency;
    }

    public function paymentDescription(string $locale): string
    {
        return $this->title;
    }

    public function paymentLines(string $locale): array
    {
        return [new PaymentLine($this->title, 1, $this->total, $this->total, 'B-'.$this->id)];
    }

    public function paymentLocale(): string
    {
        return 'uk';
    }

    public function paymentEmail(): ?string
    {
        return 'guest@example.com';
    }

    public function paymentPhone(): ?string
    {
        return null;
    }

    public function paymentReturnUrl(): ?string
    {
        return url('/bookings/'.$this->id);
    }
}
