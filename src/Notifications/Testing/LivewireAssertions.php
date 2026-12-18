<?php

namespace Hata\Notifications\Testing;

use Closure;
use Hata\Notifications\Notification;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use LogicException;
use PHPUnit\Framework\Assert;

/**
 * `assertNotified()` and `assertNotNotified()` on Livewire's `Testable` (registered by the service provider only when
 * the application runs unit tests): a toast in the last response's `hata-notify` dispatch, or still in the session list
 * (a redirect without navigate leaves it there). The argument means what it means in `Notification::assertNotified()`.
 */
class LivewireAssertions
{
    public function register(): void
    {
        $assertions = $this;

        Testable::macro('assertNotified', function (Notification|Closure|string|null $notification = null) use ($assertions): object {
            return $assertions->assert($this, $notification, true);
        });

        Testable::macro('assertNotNotified', function (Notification|Closure|string|null $notification = null) use ($assertions): object {
            return $assertions->assert($this, $notification, false);
        });
    }

    /**
     * @param  object  $testable  the `Testable` the macro is bound to
     */
    public function assert(object $testable, Notification|Closure|string|null $notification, bool $sent): object
    {
        if (! $testable instanceof Testable) {
            throw new LogicException('The notification assertions run on a Livewire Testable.');
        }

        $matches = SentNotifications::anyMatches($this->notifications($testable), $notification);

        $sent
            ? Assert::assertTrue($matches, SentNotifications::describe($notification, 'was not sent'))
            : Assert::assertFalse($matches, SentNotifications::describe($notification, 'was sent'));

        return $testable;
    }

    /**
     * @param  Testable<Component>  $testable
     * @return list<mixed>
     */
    private function notifications(Testable $testable): array
    {
        $notifications = [];

        foreach ((array) session()->get(Notification::SESSION_KEY, []) as $entry) {
            $notifications[] = is_array($entry) ? ($entry['notification'] ?? null) : null;
        }
        $effects = $testable->__get('effects');

        foreach (is_array($effects) && is_array($effects['dispatches'] ?? null) ? $effects['dispatches'] : [] as $dispatch) {
            if (is_array($dispatch) && ($dispatch['name'] ?? null) === Notification::EVENT && is_array($dispatch['params']['notifications'] ?? null)) {
                array_push($notifications, ...array_values($dispatch['params']['notifications']));
            }
        }

        return $notifications;
    }
}
