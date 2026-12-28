<?php

namespace Hata\Models;

use Hata\Database\Factories\InboxFormFactory;
use Hata\Enums\MessageStatus;
use Hata\Inbox\Messages;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A public form: an address (`url()`) that takes what any HTML form sends, on this site or another. `code` is the
 * address, random and different in every database; `key` is the name code relies on (`hata_form_url('contact')`).
 *
 * @property int $id
 * @property string $name
 * @property string $code
 * @property string|null $key
 * @property bool $is_active
 * @property string|null $redirect_url
 * @property bool $own_site_only takes messages from this site's pages alone
 * @property list<string>|null $allowed_domains the other sites that may send when it is off; empty: anywhere
 * @property int $rate_limit messages from one visitor in ten minutes
 * @property bool $bot_check asks for the check for robots (`BotCheck`), when the site has it set up
 * @property bool $notifies
 * @property int $last_number
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'key', 'is_active', 'redirect_url', 'own_site_only', 'allowed_domains', 'rate_limit', 'bot_check', 'notifies'])]
#[UseFactory(InboxFormFactory::class)]
class InboxForm extends Model
{
    /** @use HasFactory<InboxFormFactory> */
    use HasFactory;

    public const string CODE_PATTERN = '/^[A-Za-z0-9]{8}$/D';

    public const string KEY_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/D';

    public const int KEY_MAX = 64;

    private const int CODE_LENGTH = 8;

    private const string BASE62 = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'own_site_only' => true,
        'rate_limit' => 5,
        'bot_check' => false,
        'notifies' => true,
        'last_number' => 0,
    ];

    protected static function booted(): void
    {
        static::creating(function (InboxForm $form): void {
            $form->code ??= self::freshCode();
        });
        // the database deletes its messages, with no event of theirs
        static::deleting(fn (InboxForm $form) => app(Messages::class)->deleteDeliveries($form->messages()->select('id')->toBase()));
        static::deleted(fn () => app(Messages::class)->forgetCount());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'own_site_only' => 'boolean',
            'allowed_domains' => 'array',
            'rate_limit' => 'integer',
            'bot_check' => 'boolean',
            'notifies' => 'boolean',
            'last_number' => 'integer',
        ];
    }

    /**
     * @return HasMany<InboxMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(InboxMessage::class, 'form_id');
    }

    /**
     * The messages nobody has read, for a list's count.
     *
     * @return HasMany<InboxMessage, $this>
     */
    public function newMessages(): HasMany
    {
        return $this->messages()->where('status', MessageStatus::New);
    }

    /**
     * The channels picked for it.
     *
     * @return BelongsToMany<ChannelConnection, $this>
     */
    public function channels(): BelongsToMany
    {
        return $this->belongsToMany(ChannelConnection::class, 'inbox_channel_form', 'form_id', 'channel_id');
    }

    /**
     * Those of them that are on, in the order they were made: what a message goes through.
     *
     * @return Collection<int, ChannelConnection>
     */
    public function activeChannels(): Collection
    {
        return $this->channels()->where('is_active', true)->orderBy('channel_connections.id')->get();
    }

    /**
     * The form at a code, or null. The letter case counts on every database (MySQL's collation ignores it), and a
     * value that cannot be a code costs no query.
     */
    public static function findByCode(string $code): ?self
    {
        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            return null;
        }

        $form = self::query()->where('code', $code)->first();

        return $form?->code === $code ? $form : null;
    }

    /**
     * The address for a form's `action`.
     */
    public function url(): string
    {
        return route('form.receive', ['code' => $this->code]);
    }

    /**
     * Whether a page on `$host` (`hostOf()`; null: unknown) may send here. `$ownHost`, the site's own, always may, and so
     * may that of `app.url`: behind a proxy the request's host may be another.
     */
    public function allows(?string $host, string $ownHost): bool
    {
        $others = $this->own_site_only ? [] : ($this->allowed_domains ?? []);

        if (! $this->own_site_only && $others === []) {
            return true;
        }

        return $host !== null
            && in_array($host, array_map(self::hostOf(...), [$ownHost, (string) config('app.url'), ...$others]), true);
    }

    /**
     * The host of an address or of a bare domain, in the one way hosts are compared: lowercase, without `www.` and the
     * port, an international name in its ASCII form. Null when there is none.
     */
    public static function hostOf(string $address): ?string
    {
        // not parse_url(): on some systems it spoils the bytes of an international name
        preg_match('~^(?:(?:[a-z][a-z0-9+.-]*:)?//)?(?:[^/?#@]*@)?(\[[^\]]*\]|[^/?#:]*)~i', trim($address), $matches);
        $host = $matches[1] ?? '';

        if ($host === '') {
            return null;
        }

        $host = mb_strtolower($host);
        $ascii = preg_match('/[^\x00-\x7F]/', $host) === 1 ? idn_to_ascii($host) : $host;

        return preg_replace('/^www\./', '', $ascii === false ? $host : $ascii);
    }

    /**
     * A random code no form has.
     */
    private static function freshCode(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= self::BASE62[random_int(0, 61)];
            }
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }
}
