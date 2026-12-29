<?php

namespace Hata\Models;

use Hata\Database\Factories\PaymentGatewayFactory;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Concerns\HasSecretSettings;
use Hata\Payments\PaymentProviders;
use Hata\Payments\TakesReceiptLines;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A connection to a payment service, set up once in the admin; several of one service are allowed (two legal entities).
 * `type` (`monobank`, …) names its `PaymentProvider` class. `settings` is encrypted: it holds keys. Switched off, it
 * starts no attempts and still takes notices, captures and refunds. One with payments cannot be deleted.
 *
 * @property int $id
 * @property string $key in the address of its notices, made by itself
 * @property string $name
 * @property string $type
 * @property bool $is_active
 * @property bool $test_mode
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'type', 'is_active', 'test_mode', 'settings'])]
#[Hidden(['settings'])]
#[UseFactory(PaymentGatewayFactory::class)]
class PaymentGateway extends Model
{
    /** @use HasFactory<PaymentGatewayFactory> */
    use HasFactory;

    use HasSecretSettings;

    /**
     * Hata's own key in `settings`, beside the type's: whether the goods are sent for a receipt.
     */
    public const string SEND_LINES = 'send_lines';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true, 'test_mode' => false];

    protected static function booted(): void
    {
        static::creating(function (self $gateway): void {
            $gateway->key ??= strtolower((string) Str::ulid());
        });

        static::deleting(function (self $gateway): void {
            if ($gateway->payments()->exists()) {
                throw ProtectedActionException::because('hata::payments.errors.gateway_has_payments');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'test_mode' => 'boolean',
            'settings' => 'encrypted:array',
        ];
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'gateway_id');
    }

    /**
     * What a call of the provider is made with: the stored settings, and whether this is a test gateway, which some
     * services answer at another address.
     *
     * @return array<string, mixed>
     */
    public function providerSettings(): array
    {
        return [...$this->readSettings(), 'test_mode' => $this->test_mode];
    }

    /**
     * Whether the goods go to the provider for a receipt: it can take them, and the switch is on.
     */
    public function sendsLines(): bool
    {
        return app(PaymentProviders::class)->provider($this->type) instanceof TakesReceiptLines
            && (bool) ($this->readSettings()[self::SEND_LINES] ?? false);
    }
}
