<?php

namespace Hata\Notifications\Testing;

use Closure;
use Hata\Notifications\Notification;
use PHPUnit\Framework\Assert;

/**
 * The toasts sent in the running test, for `Notification::assertNotified()`. `Notification::send()` records here only
 * when the application runs unit tests, so a real request keeps nothing; the container is new for every test.
 */
class SentNotifications
{
    /** @var list<array<string, mixed>> */
    private array $sent = [];

    /**
     * @param  array<string, mixed>  $notification
     */
    public function record(array $notification): void
    {
        $this->sent[] = $notification;
    }

    public function assertSent(Notification|Closure|string|null $expected = null): void
    {
        Assert::assertTrue(self::anyMatches($this->sent, $expected), self::describe($expected, 'was not sent'));
    }

    public function assertNotSent(Notification|Closure|string|null $expected = null): void
    {
        Assert::assertFalse(self::anyMatches($this->sent, $expected), self::describe($expected, 'was sent'));
    }

    /**
     * Whether one of the notification arrays matches: any one for null, by title for a string, by the whole array but
     * its id for a notification, or by a closure that takes the array and answers true.
     *
     * @param  iterable<mixed>  $sent
     */
    public static function anyMatches(iterable $sent, Notification|Closure|string|null $expected): bool
    {
        $wanted = $expected instanceof Notification ? array_diff_key($expected->toArray(), ['id' => true]) : null;

        foreach ($sent as $notification) {
            if (! is_array($notification)) {
                continue;
            }

            if ($expected === null
                || ($expected instanceof Closure && $expected($notification) === true)
                || (is_string($expected) && ($notification['title'] ?? null) === $expected)
                || ($wanted !== null && array_diff_key($notification, ['id' => true]) == $wanted)) {
                return true;
            }
        }

        return false;
    }

    public static function describe(Notification|Closure|string|null $expected, string $what): string
    {
        return match (true) {
            $expected === null => "A notification {$what}.",
            is_string($expected) => "A notification titled [{$expected}] {$what}.",
            $expected instanceof Closure => "A notification matching the closure {$what}.",
            default => 'The notification '.json_encode(array_diff_key($expected->toArray(), ['id' => true]))." {$what}.",
        };
    }
}
