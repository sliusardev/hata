<?php

namespace Hata\Inbox\Channels;

use Closure;
use Hata\Forms\Components\TextInput;
use Hata\Inbox\DeliveryFailed;
use Hata\Inbox\MessageText;
use Hata\Models\InboxMessage;
use Illuminate\Http\Client\Response;

/**
 * The message as plain text to a chat, a group or a channel, from a bot of the site's owner
 * (https://core.telegram.org/bots/api#sendmessage). The token is part of the address, so no error names the address.
 */
final class TelegramChannel implements Channel
{
    private const string API = 'https://api.telegram.org';

    private const int TEXT_MAX = 4096;

    private const string TOKEN = '/^\d+:[A-Za-z0-9_-]+$/D';

    private const string CHAT = '/^(-?\d{1,16}|@[A-Za-z][A-Za-z0-9_]{3,31})$/D';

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
            TextInput::make('chat_id')
                ->label('hata::inbox.channels.telegram.chat_id')
                ->helperText('hata::inbox.channels.telegram.chat_id_hint')
                ->placeholder('-1001234567890')
                ->required()
                ->rules([self::matches(self::CHAT, 'hata::inbox.channels.telegram.chat_id_invalid')]),
            TextInput::make('topic_id')
                ->label('hata::inbox.channels.telegram.topic_id')
                ->helperText('hata::inbox.channels.telegram.topic_id_hint')
                ->integer()
                ->rules(['min:1']),
        ];
    }

    public function target(array $settings): string
    {
        $topic = self::text($settings, 'topic_id');

        return self::text($settings, 'chat_id').($topic === '' ? '' : ' / '.$topic);
    }

    public function send(InboxMessage $message, array $settings): Receipt
    {
        $token = self::text($settings, 'token');

        if (preg_match(self::TOKEN, $token) !== 1) {
            throw new DeliveryFailed('hata::inbox.errors.telegram_token', final: true);
        }

        $response = OutgoingRequest::post(OutgoingRequest::make(), self::API."/bot{$token}/sendMessage", array_filter([
            'chat_id' => self::text($settings, 'chat_id'),
            'message_thread_id' => (int) self::text($settings, 'topic_id'),
            'text' => MessageText::of($message, self::TEXT_MAX),
            // the first link may be the visitor's
            'link_preview_options' => ['is_disabled' => true],
        ]));

        if ($response->successful() && $response->json('ok') === true) {
            return new Receipt($response->status());
        }

        throw self::failure($response);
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
            str_contains($said, 'thread not found') => 'telegram_topic',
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
