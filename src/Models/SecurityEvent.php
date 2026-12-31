<?php

namespace Hata\Models;

use Hata\Channels\ChannelMessage;
use Hata\Channels\Deliverable;
use Hata\Channels\HasDeliveries;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Security\Network;
use Hata\Security\SecurityEventType;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * Something the site's security did, written by `SecurityLog`: what repeats is one row an hour with its `count`, what an
 * admin did a row of its own, with no `hour`. `ip` is empty for none, and an IPv6 visitor's /64 network.
 *
 * @property int $id
 * @property SecurityEventType $type
 * @property string $ip
 * @property Carbon|null $hour
 * @property int $count
 * @property int|null $user_id who did it; stays when the user is deleted
 * @property array<string, mixed>|null $data
 * @property Carbon $last_at
 */
#[Fillable(['type', 'ip', 'hour', 'count', 'user_id', 'data', 'last_at'])]
class SecurityEvent extends Model implements Deliverable
{
    use HasDeliveries;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SecurityEventType::class,
            'hour' => 'datetime',
            'count' => 'integer',
            'user_id' => 'integer',
            'data' => 'array',
            'last_at' => 'datetime',
        ];
    }

    /**
     * Who did it.
     *
     * @return BelongsTo<Authenticatable&HataUser, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(Hata::userModel());
    }

    /**
     * The visitor's address, or the one that was blocked or unblocked, as a person reads it.
     */
    public function address(): ?string
    {
        $address = $this->ip === '' ? $this->data['network'] ?? null : $this->ip;

        return is_string($address) ? Network::parse($address)?->label() ?? $address : null;
    }

    /**
     * How many accounts or letters it deleted, in words.
     */
    public function details(): ?string
    {
        return match (true) {
            isset($this->data['as']) => (string) __('hata::security.events_page.impersonated', ['name' => (string) $this->data['as']]),
            isset($this->data['count']) => trans_choice('hata::security.events_page.accounts', (int) $this->data['count']),
            isset($this->data['deleted']) => trans_choice('hata::security.events_page.letters', (int) $this->data['deleted']),
            default => null,
        };
    }

    /**
     * What the channels tell when a ceiling of the site is reached (`AttackNotice`).
     */
    public function toChannelMessage(): ChannelMessage
    {
        $locale = app(ContentLocales::class)->interfaceDefault();
        $title = (string) __('hata::security.events.'.$this->type->value, locale: $locale);
        $body = (string) __('hata::security.notice.body', locale: $locale);

        return new ChannelMessage(
            title: $title,
            fields: [(string) __('hata::security.notice.site', locale: $locale) => (string) config('app.name'), (string) __('hata::security.notice.what', locale: $locale) => $body],
            url: rtrim((string) config('app.url'), '/').Hata::panel('admin')->route('pages.security-state', absolute: false),
            event: 'security.'.$this->type->value,
            payload: ['security' => ['type' => $this->type->value, 'count' => $this->count]],
            short: config('app.name').': '.$title."\n\n".$body,
        );
    }
}
