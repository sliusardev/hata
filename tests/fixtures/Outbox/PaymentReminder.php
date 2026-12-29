<?php

namespace Tests\Fixtures\Outbox;

use Hata\Outbox\Audience;
use Hata\Outbox\OutgoingMessage;
use Illuminate\Database\Eloquent\Model;

/**
 * A customer's message that is on from the start: something does not work without it.
 */
final class PaymentReminder extends OutgoingMessage
{
    public static function key(): string
    {
        return 'reviews.payment-reminder';
    }

    public static function audience(): Audience
    {
        return Audience::Customer;
    }

    public function startsActive(): bool
    {
        return true;
    }

    public function label(): string
    {
        return 'Payment reminder';
    }

    public function group(): string
    {
        return 'Reviews';
    }

    public function placeholders(): array
    {
        return [];
    }

    public function values(Model $record): array
    {
        return [];
    }

    public function defaults(string $locale): array
    {
        return ['subject' => 'Pay', 'intro' => 'Pay', 'outro' => '', 'short' => ''];
    }

    public function layouts(): array
    {
        return ['full' => 'acme-reviews::mail.reviews-thanks-customer.full'];
    }

    public function sample(): Model
    {
        return new class extends Model {};
    }
}
