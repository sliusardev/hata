<?php

namespace Tests\Fixtures\Inbox;

use Closure;
use Hata\Channels\Channel;
use Hata\Channels\ChannelMessage;
use Hata\Channels\Receipt;
use Hata\Forms\Components\TextInput;

/**
 * A plugin's channel: keeps what it was given, or does what a test tells it to.
 */
class RecordingChannel implements Channel
{
    /**
     * @var list<array{number: int, settings: array<string, mixed>}>
     */
    public static array $sent = [];

    /**
     * @var (Closure(ChannelMessage): ?Receipt)|null
     */
    public static ?Closure $onSend = null;

    /**
     * @var (Closure(): string)|null
     */
    public static ?Closure $onTarget = null;

    public static function reset(): void
    {
        self::$sent = [];
        self::$onSend = null;
        self::$onTarget = null;
    }

    public static function type(): string
    {
        return 'recording';
    }

    public function label(): string
    {
        return 'Recording';
    }

    public function schema(): array
    {
        return [TextInput::make('room')];
    }

    public function target(array $settings): string
    {
        return self::$onTarget !== null ? (self::$onTarget)() : 'room '.($settings['room'] ?? '');
    }

    public function send(ChannelMessage $message, array $settings): Receipt
    {
        $receipt = self::$onSend !== null ? (self::$onSend)($message) : null;
        self::$sent[] = ['number' => $message->payload['message']['number'] ?? null, 'settings' => $settings];

        return $receipt ?? new Receipt;
    }
}
