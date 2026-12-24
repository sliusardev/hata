<?php

namespace Hata\Outbox;

use Hata\Channels\Deliverer;
use Hata\Channels\Deliveries;
use Hata\Channels\DeliveryFailed;
use Hata\Inbox\Contacts;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\OutgoingSetting;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The messages declared in code and their sending (`Hata::outbox()`, docs/specs/outbox.md). Bound as a singleton.
 *
 * @extends Registry<OutgoingEntry>
 */
final class Outbox extends Registry
{
    /**
     * The length of `outgoing_messages.key` and `channel_deliveries.outgoing`.
     */
    private const int KEY_MAX = 64;

    public function name(): string
    {
        return 'outgoing message';
    }

    /**
     * Adds a message, or replaces the one of its key.
     *
     * @param  OutgoingEntry|class-string<OutgoingMessage>  $entry
     */
    public function add(Entry|string $entry): static
    {
        return parent::add(is_string($entry) ? OutgoingEntry::make($entry) : $entry);
    }

    public function describe(Entry $entry): string
    {
        return "class [{$entry->message}]";
    }

    /**
     * The message of a key, or null when none is registered (its package is gone).
     */
    public function message(string $key): ?OutgoingMessage
    {
        $entry = $this->find($key);

        return $entry === null ? null : app($entry->message);
    }

    /**
     * Tells of the record, once the transaction it was stored in commits. Never throws: a message must not cost what
     * it is about.
     *
     * @param  class-string<OutgoingMessage>  $class
     */
    public function send(string $class, Model $record): void
    {
        DB::afterCommit(function () use ($class, $record): void {
            try {
                $this->store($class::key(), $record);
            } catch (Throwable $exception) {
                Log::warning('A message could not be sent.', ['message' => $class, 'record' => $record->getKey(), 'exception' => $exception::class, 'at' => $exception->getFile().':'.$exception->getLine()]);
            }
        });
    }

    /**
     * The message about its invented record, as the setting has it (saved or not): a team's through these channels, a
     * customer's to the address. Nothing is stored.
     *
     * @param  iterable<ChannelConnection>  $channels
     * @return list<string> why each failed, safe to show
     */
    public function test(OutgoingMessage $message, OutgoingSetting $setting, iterable $channels, string $address): array
    {
        try {
            $composed = app(Composer::class)->compose($message, $setting, $message->sample());
        } catch (Throwable $exception) {
            Log::warning('A test message could not be written.', ['message' => $message::key(), 'exception' => $exception::class, 'at' => $exception->getFile().':'.$exception->getLine()]);

            return [DeliveryFailed::translate('hata::inbox.errors.unexpected', null)];
        }

        if ($message::audience() === Audience::Customer) {
            $channels = [new ChannelConnection(['name' => $address, 'type' => 'email', 'settings' => ['recipients' => [$address]]])];
        }

        $failures = [];

        foreach ($channels as $channel) {
            try {
                app(Deliverer::class)->test($channel, $composed);
            } catch (DeliveryFailed $failure) {
                $failures[] = $channel->name.': '.$failure->text();
            }
        }

        return $failures;
    }

    private function store(string $key, Model $record): void
    {
        $message = $this->message($key);

        if ($message === null) {
            Log::warning('A message that is not registered is not sent.', ['message' => $key]);

            return;
        }

        $setting = OutgoingSetting::for($key);

        if (! $setting->is_active) {
            return;
        }

        $deliveries = app(Deliveries::class);

        if ($message::audience() === Audience::Customer) {
            $address = (string) $message->recipient($record);

            if (! Contacts::isEmail($address)) {
                return;
            }

            // no channel: the site's mail, to the address the record has at the attempt
            $deliveries->store($record, [['channel_id' => null, 'channel_name' => null, 'type' => 'email', 'person' => null, 'target' => ChannelDelivery::cut($address)]], $key);
        } else {
            if (! $setting->exists) {
                return;
            }

            $deliveries->storeWith(
                fn () => $setting->channels()->where('is_active', true)->orderBy('channel_connections.id')->get(),
                fn (array $rows) => DB::transaction(fn () => $deliveries->store($record, $rows, $key)),
            );
        }

        $deliveries->dispatch($record, config('hata.outbox.queue'));
    }

    protected function validate(Entry $entry): ?string
    {
        return match (true) {
            ! is_subclass_of($entry->message, OutgoingMessage::class) => "its class [{$entry->message}] does not extend ".OutgoingMessage::class,
            $entry->message::key() !== $entry->key => 'its key is not the key of its class ['.$entry->message::key().']',
            strlen($entry->key) > self::KEY_MAX => 'its key is longer than '.self::KEY_MAX.' characters',
            default => null,
        };
    }
}
