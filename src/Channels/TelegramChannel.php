<?php

namespace Hata\Channels;

use Closure;
use Hata\Forms\Components\TextInput;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/**
 * The message to each person chosen among who wrote to the bot (a group it is in is one of them), a bot of the site's owner
 * (https://core.telegram.org/bots/api#sendmessage). The token is part of the address, so no error names the address.
 */
final class TelegramChannel implements Channel, SendsToPeople
{
    private const string API = 'https://api.telegram.org';

    private const int TEXT_MAX = 4096;

    private const string TOKEN = '/^\d+:[A-Za-z0-9_-]+$/D';

    private const int NAME_MAX = 100;

    public static function type(): string
    {
        return 'telegram';
    }

    public function label(): string
    {
        return 'Telegram';
    }

    public function schema(): array
    {
        return [
            TextInput::make('token')
                ->label('hata::inbox.channels.telegram.token')
                ->helperText('hata::inbox.channels.telegram.token_hint')
                ->password()
                ->revealable()
                ->required()
                ->rules([self::matches(self::TOKEN, 'hata::inbox.channels.telegram.token_invalid')]),
        ];
    }

    /**
     * The names of who is chosen (`ChannelConnection::people()`).
     */
    public function target(array $settings): string
    {
        $chosen = array_filter((array) ($settings['people'] ?? []), fn (array $person): bool => $person['chosen']);

        return $chosen === [] ? (string) __('hata::inbox.channels.people.nobody') : implode(', ', array_column($chosen, 'name'));
    }

    /**
     * The chats of the bot's latest updates, which Telegram keeps for a day: who pressed Start or wrote, and the groups and
     * channels it was added to. What they wrote is not looked at.
     */
    public function findPeople(array $settings): FoundPeople
    {
        $bot = $this->call($settings, 'getMe')->json('result.username');
        $people = [];

        // the latest hundred
        foreach ((array) $this->call($settings, 'getUpdates', ['offset' => -100])->json('result') as $update) {
            $event = $update['message'] ?? $update['my_chat_member'] ?? $update['channel_post'] ?? null;
            $id = $event['chat']['id'] ?? null;

            if (! is_int($id)) {
                continue;
            }

            // blocked by the person, or put out of the group
            if (in_array($event['new_chat_member']['status'] ?? null, ['kicked', 'left'], true)) {
                unset($people[$id]);
            } else {
                $people[$id] = self::person($id, $event['chat']);
            }
        }

        return new FoundPeople(array_values($people), is_string($bot) ? 'https://t.me/'.$bot : null);
    }

    /**
     * @param  array<string, mixed>  $chat
     */
    private static function person(int $id, array $chat): Person
    {
        $private = ($chat['type'] ?? null) === 'private';
        $name = Str::limit(Str::squish($private ? ($chat['first_name'] ?? '').' '.($chat['last_name'] ?? '') : (string) ($chat['title'] ?? '')), self::NAME_MAX);

        return new Person(
            (string) $id,
            $name === '' ? (string) $id : $name,
            match (true) {
                isset($chat['username']) => '@'.$chat['username'],
                $private => null,
                default => (string) __('hata::inbox.channels.telegram.group'),
            },
        );
    }

    /**
     * A message with a short text goes with its bold and copyable parts and the link as a button. Should Telegram refuse
     * that (a button to an address it cannot open, such as a local one), the same goes as plain text.
     */
    public function send(ChannelMessage $message, array $settings): Receipt
    {
        $html = $message->html(self::TEXT_MAX);

        if ($html !== null && $html !== '') {
            try {
                return $this->write($settings, array_filter([
                    'text' => $html,
                    'parse_mode' => 'HTML',
                    'reply_markup' => $message->url === null ? null : ['inline_keyboard' => [[['text' => $message->linkLabel(), 'url' => $message->url]]]],
                ]));
            } catch (DeliveryFailed $failure) {
                if ($failure->final || $failure->responseCode !== 400) {
                    throw $failure;
                }
            }
        }

        return $this->write($settings, ['text' => $message->text(self::TEXT_MAX)]);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $what
     */
    private function write(array $settings, array $what): Receipt
    {
        return new Receipt($this->call($settings, 'sendMessage', [
            'chat_id' => self::text($settings, 'person'),
            ...$what,
            // the first link may be the visitor's
            'link_preview_options' => ['is_disabled' => true],
        ])->status());
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $data
     *
     * @throws DeliveryFailed
     */
    private function call(array $settings, string $method, array $data = []): Response
    {
        $token = self::text($settings, 'token');

        if (preg_match(self::TOKEN, $token) !== 1) {
            throw new DeliveryFailed('hata::inbox.errors.telegram_token', final: true);
        }

        $response = OutgoingRequest::post(OutgoingRequest::make(), self::API."/bot{$token}/{$method}", $data);

        return $response->successful() && $response->json('ok') === true ? $response : throw self::failure($response);
    }

    /**
     * By the words of Telegram's answer, which are not shown: a changed one gives only the code.
     */
    private static function failure(Response $response): DeliveryFailed
    {
        $said = $response->json('description');
        $said = is_string($said) ? strtolower($said) : '';

        $reason = match (true) {
            in_array($response->status(), [401, 404], true) => 'telegram_token',
            $response->json('parameters.migrate_to_chat_id') !== null => 'telegram_moved',
            str_contains($said, 'chat not found') => 'telegram_chat',
            // another service takes the bot's updates
            $response->status() === 409 => 'telegram_busy',
            $response->status() === 403, str_contains($said, 'not enough rights'), str_contains($said, 'have no rights') => 'telegram_access',
            default => null,
        };

        return $reason === null
            ? new DeliveryFailed('hata::inbox.errors.http', $response->status())
            : new DeliveryFailed("hata::inbox.errors.{$reason}", $response->status(), final: true);
    }

    private static function matches(string $pattern, string $error): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($pattern, $error): void {
            if (! is_string($value) || preg_match($pattern, trim($value)) !== 1) {
                $fail(__($error));
            }
        };
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function text(array $settings, string $name): string
    {
        $value = $settings[$name] ?? '';

        return is_string($value) || is_int($value) ? trim((string) $value) : '';
    }
}
