<?php

namespace Hata\Models;

use Hata\Database\Factories\InboxMessageFactory;
use Hata\Enums\MessageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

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

    public const null UPDATED_AT = null;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'new'];

    protected static function booted(): void
    {
        static::saving(function (InboxMessage $message): void {
            if ($message->isDirty('data')) {
                $message->search_text = self::searchText($message->data);
            }
        });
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
     * Every value in lowercase, a line each. Lowercased here, since `LOWER` on SQLite knows only Latin letters; without
     * null bytes, which PostgreSQL's text refuses.
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function searchText(array $data): string
    {
        return str_replace("\0", '', mb_strtolower(implode("\n", array_filter(Arr::flatten($data), fn (mixed $value): bool => $value !== ''))));
    }
}
