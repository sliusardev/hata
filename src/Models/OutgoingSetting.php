<?php

namespace Hata\Models;

use Hata\Hata;
use Hata\Outbox\Audience;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * What the admin keeps of a message declared in code: its switch, layout, words by language and channels. No row until
 * it is saved; the code's defaults count until then.
 *
 * @property int $id
 * @property string $key
 * @property bool $is_active
 * @property string|null $layout
 * @property array<string, array<string, string|null>>|null $texts
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'is_active', 'layout', 'texts'])]
class OutgoingSetting extends Model
{
    protected $table = 'outgoing_messages';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'texts' => 'array'];
    }

    /**
     * The stored setting of a message, or an unsaved one with the defaults: a team's message is on, a customer's off.
     */
    public static function for(string $key): self
    {
        return self::query()->where('key', $key)->first()
            ?? new self(['key' => $key, 'is_active' => Hata::outbox()->message($key)?->audience() === Audience::Team]);
    }

    /**
     * @return BelongsToMany<ChannelConnection, $this>
     */
    public function channels(): BelongsToMany
    {
        return $this->belongsToMany(ChannelConnection::class, 'channel_outgoing_message', 'outgoing_message_id', 'channel_id');
    }
}
