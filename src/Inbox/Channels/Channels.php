<?php

namespace Hata\Inbox\Channels;

use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;

/**
 * The registry of the ways a form's messages go on (`Hata::channels()`). Bound as a singleton that holds Hata's own and
 * the site's (`hata.forms.channels`) from the start; no channel is made before somebody asks for it.
 *
 * @extends Registry<ChannelEntry>
 */
final class Channels extends Registry
{
    /**
     * The length of `inbox_channels.type`.
     */
    private const int TYPE_MAX = 64;

    public function name(): string
    {
        return 'form channel';
    }

    /**
     * Adds a channel, or replaces the one of its type.
     *
     * @param  ChannelEntry|class-string<Channel>  $entry
     */
    public function add(Entry|string $entry): static
    {
        return parent::add(is_string($entry) ? ChannelEntry::make($entry) : $entry);
    }

    public function describe(Entry $entry): string
    {
        return "class [{$entry->channel}]";
    }

    /**
     * The types in order, without loading their classes: the admin's "Add channel" is made of them.
     *
     * @return list<string>
     */
    public function types(): array
    {
        $entries = $this->resolve()['entries'];
        uasort($entries, fn (ChannelEntry $a, ChannelEntry $b): int => $a->order <=> $b->order);

        return array_keys($entries);
    }

    /**
     * The secrets among a channel's fields: its `password()` inputs.
     *
     * @param  array<mixed>  $schema
     * @return list<TextInput>
     */
    public static function secretFields(array $schema): array
    {
        $secrets = [];

        foreach ($schema as $item) {
            if ($item instanceof Section) {
                array_push($secrets, ...self::secretFields($item->fields));
            } elseif ($item instanceof TextInput && $item->isPassword) {
                $secrets[] = $item;
            }
        }

        return $secrets;
    }

    /**
     * The channel of a type, or null when none is registered (its plugin is gone).
     */
    public function channel(string $type): ?Channel
    {
        $entry = $this->find($type);

        return $entry === null ? null : app($entry->channel);
    }

    /**
     * The name of a type for the admin; the type itself when none is registered.
     */
    public function label(string $type): string
    {
        return $this->channel($type)?->label() ?? $type;
    }

    protected function validate(Entry $entry): ?string
    {
        return match (true) {
            ! is_subclass_of($entry->channel, Channel::class) => "its class [{$entry->channel}] does not implement ".Channel::class,
            $entry->channel::type() !== $entry->key => 'its key is not the type of its class ['.$entry->channel::type().']',
            strlen($entry->key) > self::TYPE_MAX => 'its key is longer than '.self::TYPE_MAX.' characters',
            default => null,
        };
    }
}
