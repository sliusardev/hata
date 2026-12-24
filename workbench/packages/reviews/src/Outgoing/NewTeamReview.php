<?php

namespace Acme\Reviews\Outgoing;

use Acme\Reviews\Models\Review;
use Hata\Outbox\Audience;
use Hata\Outbox\OutgoingMessage;
use Illuminate\Database\Eloquent\Model;

/**
 * A new review, told to the site's team.
 */
final class NewTeamReview extends OutgoingMessage
{
    public static function key(): string
    {
        return 'reviews.new-team';
    }

    public static function audience(): Audience
    {
        return Audience::Team;
    }

    public function label(): string
    {
        return (string) __('acme-reviews::outgoing.team.label');
    }

    public function group(): string
    {
        return (string) __('acme-reviews::panel.menu');
    }

    public function placeholders(): array
    {
        return ['author' => (string) __('acme-reviews::outgoing.author'), 'rating' => (string) __('acme-reviews::outgoing.rating')];
    }

    /**
     * @param  Review  $record
     */
    public function values(Model $record): array
    {
        return ['author' => $record->author, 'rating' => (string) $record->rating];
    }

    public function defaults(string $locale): array
    {
        return [
            'subject' => (string) __('acme-reviews::outgoing.team.subject', locale: $locale),
            'intro' => (string) __('acme-reviews::outgoing.team.intro', locale: $locale),
            'outro' => '',
            'short' => (string) __('acme-reviews::outgoing.team.short', locale: $locale),
        ];
    }

    public function layouts(): array
    {
        return ['full' => 'acme-reviews::mail.reviews-new-team.full'];
    }

    /**
     * @param  Review  $record
     */
    public function viewData(Model $record): array
    {
        return ['review' => $record];
    }

    /**
     * @param  Review  $record
     */
    public function url(Model $record): string
    {
        return url("/admin/reviews/{$record->id}");
    }

    /**
     * @param  Review  $record
     */
    public function payload(Model $record): array
    {
        return ['review' => $record->id, 'message' => ['number' => $record->id]];
    }

    public function sample(): Review
    {
        return (new Review)->forceFill(['id' => 1, 'author' => 'Olena', 'rating' => 5]);
    }
}
