<?php

namespace Hata\Models;

use Hata\Database\Factories\InboxChannelFactory;
use Hata\Forms\Components\TextInput;
use Hata\Inbox\Channels\BindsSecrets;
use Hata\Inbox\Channels\Channels;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * A connection the forms' messages go on through, set up once ("Managers' Telegram") and picked by any number of forms.
 * `type` (`email`, `webhook`, …) names its `Channel` class. `settings` is encrypted: it may hold tokens.
 *
 * @property int $id
 * @property string $name
 * @property string $type
 * @property bool $is_active
 * @property array<string, mixed>|null $settings
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'type', 'is_active', 'settings'])]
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
            'is_active' => 'boolean',
            'settings' => 'encrypted:array',
        ];
    }

    /**
     * The forms that use it.
     *
     * @return BelongsToMany<InboxForm, $this>
     */
    public function forms(): BelongsToMany
    {
        return $this->belongsToMany(InboxForm::class, 'inbox_channel_form', 'channel_id', 'form_id');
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
     * form). Settings that cannot be read are replaced. Where the secrets belong to an address (`BindsSecrets`) and it
     * changes, none is kept: one still in use must be among the changes.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws ValidationException naming the secrets to type again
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

        $this->settings = [...$this->withoutStaleSecrets($stored, $changes), ...$changes];

        return $this;
    }

    /**
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function withoutStaleSecrets(array $stored, array $changes): array
    {
        $channel = app(Channels::class)->channel($this->type);
        $settings = [...$stored, ...$changes];

        if ($stored === [] || ! $channel instanceof BindsSecrets || $channel->secretsAreFor($stored) === $channel->secretsAreFor($settings)) {
            return $stored;
        }

        $kept = array_filter(array_map(fn (TextInput $field): string => $field->name, Channels::secretFields($channel->schema())), fn (string $name): bool => filled($stored[$name] ?? null) && ! filled($changes[$name] ?? null));
        $missing = array_intersect($kept, $channel->secretsInUse($settings));

        if ($missing !== []) {
            throw ValidationException::withMessages(array_fill_keys($missing, (string) __('hata::inbox.channels.secret_again')));
        }

        return array_diff_key($stored, array_flip($kept));
    }
}
