<?php

namespace Tests\Fixtures\Widgets;

use Hata\Widgets\NoticeWidget;
use Hata\Widgets\NoticeWidget\NoticeAction;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Test-only notice whose message, colour, actions and dismissal a test sets.
 */
class ServiceNoticeWidget extends NoticeWidget
{
    public static string|Htmlable $text = 'Service-Message';

    public static string $tone = 'info';

    public static bool $dismissible = false;

    /**
     * @var list<NoticeAction>
     */
    public static array $links = [];

    protected ?string $heading = 'Service-Heading';

    public static function forget(): void
    {
        self::$text = 'Service-Message';
        self::$tone = 'info';
        self::$dismissible = false;
        self::$links = [];
    }

    public function getMessage(): string|Htmlable
    {
        return self::$text;
    }

    public function getColor(): string
    {
        return self::$tone;
    }

    public function getActions(): array
    {
        return self::$links;
    }

    public function isDismissible(): bool
    {
        return self::$dismissible;
    }
}
