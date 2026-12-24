<?php

namespace Hata\Models;

use Hata\Channels\BindsSecrets;
use Hata\Channels\Channels;
use Hata\Channels\FoundPeople;
use Hata\Database\Factories\ChannelConnectionFactory;
use Hata\Forms\Components\TextInput;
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
 * A connection messages leave the site through, set up once ("Managers' Telegram") and picked wherever something is told.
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
#[UseFactory(ChannelConnectionFactory::class)]
class ChannelConnection extends Model
{
    /** @use HasFactory<ChannelConnectionFactory> */
    use HasFactory;

    /**
     * Hata's own keys in `settings`, beside the type's.
     */
    private const string PEOPLE = 'people';

    private const string PEOPLE_URL = 'people_url';

    private const int OTHERS_MAX = 100;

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
     * The declared messages it is ticked on.
     *
     * @return BelongsToMany<OutgoingSetting, $this>
     */
    public function outgoing(): BelongsToMany
    {
        return $this->belongsToMany(OutgoingSetting::class, 'channel_outgoing_message', 'channel_id', 'outgoing_message_id');
    }

    /**
     * @return HasMany<ChannelDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(ChannelDelivery::class, 'channel_id');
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
     * Whom a channel that sends to people one by one (`SendsToPeople`) knows, by id: who wrote to it, chosen or not.
     *
     * @return array<string, array{name: string, about: string|null, chosen: bool}>
     *
     * @throws DecryptException
     */
    public function people(): array
    {
        $people = [];

        foreach ((array) ($this->readSettings()[self::PEOPLE] ?? []) as $person) {
            $people[(string) $person['id']] = ['name' => $person['name'], 'about' => $person['about'], 'chosen' => $person['chosen']];
        }

        return $people;
    }

    /**
     * The people chosen, id => name.
     *
     * @return array<string, string>
     *
     * @throws DecryptException
     */
    public function chosenPeople(): array
    {
        return array_map(fn (array $person): string => $person['name'], array_filter($this->people(), fn (array $person): bool => $person['chosen']));
    }

    /**
     * Where people go to be found.
     */
    public function peopleUrl(): ?string
    {
        return $this->readSettings()[self::PEOPLE_URL] ?? null;
    }

    /**
     * Adds who was found, none of them chosen, and gives the known ones their present names. A messenger tells of a
     * person for a day only, so who was found once stays; of the ones not chosen the latest hundred.
     */
    public function addPeople(FoundPeople $found): static
    {
        $people = $this->people();

        foreach ($found->people as $person) {
            $people[$person->id] = ['name' => $person->name, 'about' => $person->about, 'chosen' => $people[$person->id]['chosen'] ?? false];
        }

        $others = array_filter($people, fn (array $person): bool => ! $person['chosen']);

        return $this->storePeople(array_diff_key($people, array_slice($others, 0, -self::OTHERS_MAX, true)), $found->url);
    }

    /**
     * @param  list<string>  $ids
     */
    public function choosePeople(array $ids): static
    {
        $people = $this->people();

        foreach ($people as $id => $person) {
            $people[$id]['chosen'] = in_array((string) $id, $ids, true);
        }

        return $this->storePeople($people, $this->peopleUrl());
    }

    /**
     * @param  array<array-key, array{name: string, about: string|null, chosen: bool}>  $people
     */
    private function storePeople(array $people, ?string $url): static
    {
        $this->settings = [
            ...$this->readSettings(),
            // a list: a number as a key would not stay a string
            self::PEOPLE => array_map(fn (int|string $id, array $person): array => ['id' => (string) $id, ...$person], array_keys($people), array_values($people)),
            self::PEOPLE_URL => $url,
        ];

        return $this;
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
