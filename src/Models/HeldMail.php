<?php

namespace Hata\Models;

use Hata\Channels\DeliveryFailed;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A letter held while the mail is paused (`Hata\Security\HeldMails`). It is deleted once it is sent, so a row is a letter
 * that waits, is being sent (`claimed_at`) or has failed for good (`failed_at`, with why).
 *
 * @property int $id
 * @property string $kind the class of its notification or mailable, or `other`
 * @property list<string> $recipients
 * @property string $subject
 * @property string $message the serialized letter
 * @property string $mailer
 * @property int $attempts
 * @property Carbon|null $release_at no earlier than this: the next attempt after a failure
 * @property Carbon|null $claimed_at
 * @property Carbon|null $expires_at when the link in it dies
 * @property Carbon|null $failed_at
 * @property string|null $error a translation key
 * @property int|null $response_code
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['kind', 'recipients', 'subject', 'message', 'mailer', 'attempts', 'release_at', 'claimed_at', 'expires_at', 'failed_at', 'error', 'response_code'])]
#[Hidden(['recipients', 'subject', 'message'])]
class HeldMail extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recipients' => 'encrypted:array',
            'subject' => 'encrypted',
            'message' => 'encrypted',
            'attempts' => 'integer',
            'release_at' => 'datetime',
            'claimed_at' => 'datetime',
            'expires_at' => 'datetime',
            'failed_at' => 'datetime',
            'response_code' => 'integer',
        ];
    }

    /**
     * The letters that are still to go.
     *
     * @return Builder<HeldMail>
     */
    public static function waiting(): Builder
    {
        return self::query()
            ->whereNull('failed_at')
            ->whereNull('claimed_at')
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * Why it could not be sent, in the current language.
     */
    public function errorText(): ?string
    {
        return $this->error === null ? null : DeliveryFailed::translate($this->error, $this->response_code);
    }
}
