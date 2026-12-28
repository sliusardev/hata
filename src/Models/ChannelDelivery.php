<?php

namespace Hata\Models;

use Hata\Channels\DeliveryFailed;
use Hata\Database\Factories\ChannelDeliveryFactory;
use Hata\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One message about a record (`subject`) on its way through one channel. The row is the truth about the delivery, not a queued job. `channel_name`,
 * `type` and `target` (for display, no secrets) stay when the channel is deleted. `error` is a translation key or plain text:
 * `errorText()` shows it.
 *
 * @property int $id
 * @property string $subject_type
 * @property int $subject_id
 * @property string|null $outgoing the key of the message declared in code, null when the subject says itself what is sent (`Deliverable`)
 * @property int|null $channel_id
 * @property string|null $channel_name
 * @property string $type
 * @property string|null $person whom it is for, in a channel that sends to people one by one (`SendsToPeople`)
 * @property string|null $target
 * @property DeliveryStatus $status
 * @property int $attempts
 * @property Carbon|null $next_attempt_at
 * @property int|null $response_code
 * @property string|null $error
 * @property Carbon|null $sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['subject_type', 'subject_id', 'outgoing', 'channel_id', 'channel_name', 'type', 'person', 'target', 'status', 'attempts', 'next_attempt_at', 'response_code', 'error', 'sent_at'])]
#[UseFactory(ChannelDeliveryFactory::class)]
class ChannelDelivery extends Model
{
    /** @use HasFactory<ChannelDeliveryFactory> */
    use HasFactory;

    private const int TEXT_MAX = 500;

    /**
     * The `error` of a pending one that waits for the end of the mail's pause. It has no next attempt till then, so
     * nobody looks at it every minute.
     */
    public const string MAIL_PAUSED = 'hata::inbox.errors.mail_paused';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'pending', 'attempts' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_id' => 'integer',
            'channel_id' => 'integer',
            'status' => DeliveryStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'response_code' => 'integer',
            'sent_at' => 'datetime',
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
     * @return BelongsTo<ChannelConnection, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(ChannelConnection::class, 'channel_id');
    }

    /**
     * The letters that wait for the mail to be resumed.
     *
     * @return Builder<ChannelDelivery>
     */
    public static function waitingForMail(): Builder
    {
        return self::query()->where('status', DeliveryStatus::Pending)->whereNull('next_attempt_at')->where('error', self::MAIL_PAUSED);
    }

    /**
     * Why the last attempt failed, in the current language; null when it did not.
     */
    public function errorText(): ?string
    {
        return $this->error === null ? null : DeliveryFailed::translate($this->error, $this->response_code);
    }

    /**
     * Text as `target` and `error` hold it: valid UTF-8, no null bytes (PostgreSQL refuses them), 500 characters.
     */
    public static function cut(string $text): string
    {
        return mb_substr(str_replace("\0", '', mb_scrub($text, 'UTF-8')), 0, self::TEXT_MAX);
    }
}
