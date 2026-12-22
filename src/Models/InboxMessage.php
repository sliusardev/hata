<?php

namespace Hata\Models;

use Hata\Database\Factories\InboxMessageFactory;
use Hata\Enums\MessageStatus;
use Hata\Inbox\Messages;
use Hata\Models\Concerns\HasSearchIndex;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * What a visitor sent to a public form. `data` holds the fields as they were typed, never escaped: whatever shows them
 * escapes them. `ip` is masked (`MaskedIp`); `search_text` follows `data` on save.
 *
 * @property int $id
 * @property int $form_id
 * @property int $number
 * @property array<array-key, string|array<array-key, mixed>> $data
 * @property MessageStatus $status
 * @property string|null $note
 * @property string|null $search_text
 * @property string|null $page_url
 * @property string|null $user_agent
 * @property string|null $ip
 * @property Carbon|null $created_at
 * @property Carbon|null $read_at
 */
#[Fillable(['form_id', 'number', 'data', 'status', 'note', 'page_url', 'user_agent', 'ip', 'read_at'])]
#[UseFactory(InboxMessageFactory::class)]
class InboxMessage extends Model
{
    /** @use HasFactory<InboxMessageFactory> */
    use HasFactory;

    use HasSearchIndex;

    /**
     * How much of the first field `senderName()` keeps.
     */
    private const int SENDER_MAX = 80;

    public const null UPDATED_AT = null;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'new'];

    protected static function booted(): void
    {
        // whatever changes the count of new messages; an update past the models clears it itself (`Messages`)
        static::saved(function (InboxMessage $message): void {
            if ($message->wasRecentlyCreated ? $message->status === MessageStatus::New : $message->wasChanged('status')) {
                app(Messages::class)->forgetCount();
            }
        });
        static::deleted(fn () => app(Messages::class)->forgetCount());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'form_id' => 'integer',
            'number' => 'integer',
            'data' => 'json:unicode',
            'status' => MessageStatus::class,
            'read_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<InboxForm, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(InboxForm::class, 'form_id');
    }

    /**
     * @return HasMany<InboxDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(InboxDelivery::class, 'message_id');
    }

    /**
     * The fields that were filled in, each as one text, not escaped: a group of checkboxes or a nested name as "a, b".
     *
     * @return array<array-key, string> name => text
     */
    public function filledFields(): array
    {
        $texts = array_map(
            fn (string|array $value): string => implode(', ', array_filter(Arr::flatten([$value]), fn (mixed $item): bool => $item !== '')),
            $this->data,
        );

        return array_filter($texts, fn (string $text): bool => trim($text) !== '');
    }

    /**
     * Who wrote, as a list shows it: the first field that was filled in, on one line, not escaped. Null when none was.
     */
    public function senderName(): ?string
    {
        $first = Arr::first($this->filledFields());

        return $first === null ? null : Str::limit(Str::squish($first), self::SENDER_MAX);
    }

    protected function searchIndexColumn(): string
    {
        return 'search_text';
    }

    /**
     * Every value, a line each; without null bytes, which PostgreSQL's text refuses.
     */
    protected function searchIndexSource(): string
    {
        return str_replace("\0", '', implode("\n", array_filter(Arr::flatten($this->data), fn (mixed $value): bool => $value !== '')));
    }
}
