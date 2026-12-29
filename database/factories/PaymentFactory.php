<?php

namespace Hata\Database\Factories;

use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Payments\PaymentMode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A payment made by hand, with no attempt yet.
 *
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @var class-string<Payment>
     */
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'token' => Str::random(26),
            'locale' => 'en',
            'gateway_id' => PaymentGateway::factory(),
            'mode' => PaymentMode::Charge,
            'amount' => 10000,
            'currency' => 'UAH',
            'description' => 'Consultation',
        ];
    }
}
