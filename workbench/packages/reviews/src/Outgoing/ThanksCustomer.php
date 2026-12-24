<?php

namespace Acme\Reviews\Outgoing;

use Acme\Reviews\Models\Review;
use Hata\Outbox\Audience;
use Hata\Outbox\OutgoingMessage;
use Illuminate\Database\Eloquent\Model;

/**
 * Thanks to who wrote a review, by email.
 */
final class ThanksCustomer extends OutgoingMessage
{
    public static function key(): string
    {
        return 'reviews.thanks-customer';
    }

    public static function audience(): Audience
    {
        return Audience::Customer;
    }

    public function label(): string
    {
        return (string) __('acme-reviews::outgoing.customer.label');
    }

    public function group(): string
    {
        return (string) __('acme-reviews::panel.menu');
    }

    public function placeholders(): array
    {
        return ['author' => (string) __('acme-reviews::outgoing.author')];
    }

    /**
     * @param  Review  $record
     */
    public function values(Model $record): array
    {
        return ['author' => $record->author];
    }

    public function defaults(string $locale): array
    {
        return [
            'subject' => (string) __('acme-reviews::outgoing.customer.subject', locale: $locale),
            'intro' => (string) __('acme-reviews::outgoing.customer.intro', locale: $locale),
            'outro' => '',
            'short' => '',
        ];
    }

    public function layouts(): array
    {
        return ['full' => 'acme-reviews::mail.reviews-thanks-customer.full'];
    }

    /**
     * @param  Review  $record
     */
    public function recipient(Model $record): ?string
    {
        return $record->email;
    }

    /**
     * @param  Review  $record
     */
    public function locale(Model $record): ?string
    {
        return $record->locale;
    }

    public function sample(): Review
    {
        return (new Review)->forceFill(['id' => 1, 'author' => 'Olena', 'rating' => 5]);
    }
}
