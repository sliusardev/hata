<?php

namespace Hata\Models;

use Hata\Database\Factories\InboxChannelFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A way a form's messages go on (`type`: `email`, `webhook`, …). `settings` is encrypted: it may hold tokens.
 *
 * @property int $id
 * @property int $form_id
 * @property string $type
 * @property bool $is_active
 * @property array<string, mixed>|null $settings
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['form_id', 'type', 'is_active', 'settings'])]
#[Hidden(['settings'])]
#[UseFactory(InboxChannelFactory::class)]
class InboxChannel extends Model
{
    /** @use HasFactory<InboxChannelFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'form_id' => 'integer',
            'is_active' => 'boolean',
            'settings' => 'encrypted:array',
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
        return $this->hasMany(InboxDelivery::class, 'channel_id');
    }

    /**
     * The settings, empty when there are none.
     *
     * @return array<string, mixed>
     *
     * @throws DecryptException when they were stored under another `APP_KEY`
     */
    public function readSettings(): array
    {
        return $this->settings ?? [];
    }

    /**
     * Sets the given settings over the stored ones, which stay where nothing is given (a secret left empty in its
     * form). Settings that cannot be read are replaced.
     *
     * @param  array<string, mixed>  $changes
     */
    public function mergeSettings(array $changes): static
    {
        try {
            $stored = $this->readSettings();
        } catch (DecryptException) {
            $stored = [];
            // a save compares the new value with the old one, which would try to read it again
            $this->original['settings'] = null;
        }

        $this->settings = [...$stored, ...$changes];

        return $this;
    }
}
