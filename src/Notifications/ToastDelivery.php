<?php

namespace Hata\Notifications;

use Flux\Flux;
use Hata\Livewire\Notifications\DatabaseNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Livewire\Features\SupportEvents\Event;
use Throwable;

/**
 * Takes the toasts waiting in the session (`Notification::SESSION_KEY`, entries `{token, notification, sentAt, peekedAt?}`)
 * to the browser, as one `hata-notify` event:
 *
 * - at the end of a Livewire update request (`intoLivewireResponse()`, Livewire's `response` hook): once per HTTP
 *   request however many components it batched, also when a component redirects with `navigate: true` (the stack is
 *   persisted, so the toast stays through the navigation); a redirect without navigate is a full page load, so the list
 *   stays in the session for that page;
 * - on a full page render (`forPage()`, the `<x-hata::notifications.flash>` element of the layouts). A `wire:navigate`
 *   request shows the list but leaves it in the session: Livewire sends its hover and mousedown prefetches with the
 *   same `X-Livewire-Navigate` header as the navigation itself, so the server cannot tell a page that will be shown
 *   from one that may be dropped. A peeked entry is stamped (`peekedAt`) and dropped a minute later; the stack skips a
 *   delivery token it has already shown, so the later pull draws nothing twice.
 *
 * The event carries the icons its notifications and actions name, drawn here by Flux (`icons`: `variant:name` to SVG),
 * since the browser cannot draw a Flux icon by its name. The four status icons are in the stack's own markup.
 */
class ToastDelivery
{
    /** Seconds a peeked entry stays in the session: long enough for the navigation it was peeked for. */
    public const int PEEK_SECONDS = 60;

    /**
     * Seconds any entry waits in the session: a toast sent before a redirect to a page that draws none (the public
     * site) is not shown minutes later on some admin page.
     */
    public const int MAX_AGE_SECONDS = 120;

    /** @var array<string, ?string> */
    private array $icons = [];

    /**
     * The list in the session, taken out of it.
     *
     * @return list<array{token: string, notification: array<string, mixed>, sentAt?: int, peekedAt?: int}>
     */
    public function pull(): array
    {
        $entries = $this->entries();

        session()->forget(Notification::SESSION_KEY);

        return $entries;
    }

    /**
     * The list in the session, left there with each entry stamped as peeked (the first time only).
     *
     * @return list<array{token: string, notification: array<string, mixed>, sentAt?: int, peekedAt?: int}>
     */
    public function peek(): array
    {
        $now = now()->getTimestamp();
        $entries = array_map(fn (array $entry): array => ['peekedAt' => $now, ...$entry], $this->entries());

        $entries === [] ? session()->forget(Notification::SESSION_KEY) : session()->put(Notification::SESSION_KEY, $entries);

        return $entries;
    }

    /**
     * The event's detail for a full page render, or null when there is nothing to show.
     *
     * @return array{notifications: list<array<string, mixed>>, tokens: list<string>, icons: array<string, string>}|null
     */
    public function forPage(Request $request): ?array
    {
        if (! app()->bound('session') || ! $request->hasSession()) {
            return null;
        }

        $entries = $request->hasHeader('X-Livewire-Navigate') ? $this->peek() : $this->pull();

        return $entries === [] ? null : $this->detail($entries);
    }

    /**
     * Livewire's update response with one `hata-notify` dispatch (and, when asked for, one `hata-notifications-changed`)
     * added to one component's effects: its carrier.
     *
     * The carrier is the last component whose message the browser cannot drop. A message of polls only is cancelled
     * when a user's action on that component starts while it is in flight, and its effects go with it (Livewire's
     * `interceptAction`), so a poll (a widget's, or the bell's when its panel opts in) never carries a toast; a
     * `wire:model.live` message may be superseded by the next one, so it carries only when nothing better is in the
     * request. A component redirecting with
     * `navigate: true` is preferred. With no carrier, or when a component leaves by a full page load, the list stays in
     * the session for the next request or page. The bell's refresh (`BellRefresh`) rides on the carrier, else on any
     * component, a poll too: a lost one only delays the count.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<mixed>|null  $request  the request's `components` (same order as the response's), for their calls
     * @return array<string, mixed>
     */
    public function intoLivewireResponse(array $payload, ?array $request = null): array
    {
        $refreshBell = app(BellRefresh::class)->take();
        $toasts = session()->has(Notification::SESSION_KEY);

        if ((! $toasts && ! $refreshBell) || ! is_array($payload['components'] ?? null)) {
            return $payload;
        }

        $carrier = null;
        $rank = 0;
        $any = null;

        foreach ($payload['components'] as $index => $component) {
            $effects = is_array($component) ? ($component['effects'] ?? null) : null;

            if (! is_array($effects)) {
                continue;
            }

            if (! empty($effects['redirect']) && empty($effects['redirectUsingNavigate'])) {
                return $payload;
            }

            $any = $index;
            $componentRank = $this->carrierRank($effects, is_array($request[$index] ?? null) ? $request[$index] : null);

            if ($componentRank > 0 && $componentRank >= $rank) {
                [$carrier, $rank] = [$index, $componentRank];
            }
        }

        $entries = $toasts && $carrier !== null ? $this->pull() : [];

        if ($entries !== []) {
            $payload['components'][$carrier]['effects']['dispatches'][] = (new Event(Notification::EVENT, $this->detail($entries)))->serialize();
        }

        // a lost refresh costs only a late count (the next page, or poll), so it rides on any component, a poll too
        if ($refreshBell && ($carrier ?? $any) !== null) {
            $payload['components'][$carrier ?? $any]['effects']['dispatches'][] = (new Event(DatabaseNotifications::CHANGED_EVENT, []))->serialize();
        }

        return $payload;
    }

    /**
     * How sure a component's message is to reach the browser: 0 never carries (polls only), 1 a `wire:model.live` sync
     * only, 2 anything else, 3 a redirect (with navigate: one without has left already).
     *
     * @param  array<string, mixed>  $effects
     * @param  array<mixed>|null  $message  the request's message of this component; null in a test without one
     */
    private function carrierRank(array $effects, ?array $message): int
    {
        if (! empty($effects['redirect'])) {
            return 3;
        }

        $types = array_map(
            fn (mixed $call): mixed => is_array($call) && is_array($call['metadata'] ?? null) ? ($call['metadata']['type'] ?? null) : null,
            is_array($message['calls'] ?? null) ? array_values($message['calls']) : [],
        );

        if ($types !== [] && array_filter($types, fn (mixed $type): bool => $type !== 'poll') === []) {
            return 0;
        }

        if ($types !== [] && array_filter($types, fn (mixed $type): bool => $type !== 'model.live') === []) {
            return 1;
        }

        return 2;
    }

    /**
     * @param  list<array{token: string, notification: array<string, mixed>, sentAt?: int, peekedAt?: int}>  $entries
     * @return array{notifications: list<array<string, mixed>>, tokens: list<string>, icons: array<string, string>}
     */
    public function detail(array $entries): array
    {
        $notifications = array_column($entries, 'notification');

        return [
            'notifications' => $notifications,
            'tokens' => array_column($entries, 'token'),
            'icons' => $this->icons($notifications),
        ];
    }

    /**
     * The SVGs of the icons the notifications (`outline`) and their actions (`micro`) name, `variant:name` to SVG: for
     * the event's detail and the bell's items. A name Flux does not have draws none. The four status icons are left
     * out: the toast stack prints them once as static markup (`<x-hata::notifications.toasts>`, in every layout that
     * draws a toast or the bell) and registers them for both on start.
     *
     * @param  list<array<string, mixed>>  $notifications  arrays of `Notification::toArray()`
     * @return array<string, string>
     */
    public function icons(array $notifications): array
    {
        $keys = [];

        foreach ($notifications as $notification) {
            if (is_string($notification['icon'] ?? null) && ! in_array($notification['icon'], Notification::STATUSES, true)) {
                $keys[] = 'outline:'.$notification['icon'];
            }

            foreach (is_array($notification['actions'] ?? null) ? $notification['actions'] : [] as $action) {
                if (is_array($action) && is_string($action['icon'] ?? null)) {
                    $keys[] = 'micro:'.$action['icon'];
                }
            }
        }

        return $this->iconsFor(array_values(array_unique($keys)));
    }

    /**
     * The entries in the session that are still to be shown, each notification checked again: one that no longer
     * passes is dropped and reported; one peeked over `PEEK_SECONDS` ago, or sent over `MAX_AGE_SECONDS` ago, is
     * dropped.
     *
     * @return list<array{token: string, notification: array<string, mixed>, sentAt?: int, peekedAt?: int}>
     */
    private function entries(): array
    {
        $list = session()->get(Notification::SESSION_KEY, []);
        $now = now()->getTimestamp();
        $entries = [];

        foreach (is_array($list) ? $list : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['token'] ?? null) || ! is_array($entry['notification'] ?? null)) {
                continue;
            }

            if ((isset($entry['peekedAt']) && (int) $entry['peekedAt'] < $now - self::PEEK_SECONDS)
                || (isset($entry['sentAt']) && (int) $entry['sentAt'] < $now - self::MAX_AGE_SECONDS)) {
                continue;
            }

            try {
                $entries[] = [
                    'token' => $entry['token'],
                    'notification' => Notification::fromArray($entry['notification'])->toArray(),
                    ...(isset($entry['sentAt']) ? ['sentAt' => (int) $entry['sentAt']] : []),
                    ...(isset($entry['peekedAt']) ? ['peekedAt' => (int) $entry['peekedAt']] : []),
                ];
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $entries;
    }

    /**
     * Memoized for the life of the process (an Octane or queue worker keeps them; under FPM it is one request). A name
     * Flux has no view for is not rendered (a failed render inside a page would flush the view factory's state); the
     * try/catch is only a backstop. `index` is Flux's delegating view, not an icon.
     *
     * @param  list<string>  $keys  `variant:name`
     * @return array<string, string>
     */
    private function iconsFor(array $keys): array
    {
        $icons = [];

        foreach ($keys as $key) {
            if (! array_key_exists($key, $this->icons)) {
                [$variant, $name] = explode(':', $key, 2);

                if ($name === 'index' || ! Flux::componentExists('icon.'.$name)) {
                    $this->icons[$key] = null;

                    continue;
                }

                try {
                    $svg = trim(Blade::render('<flux:icon :icon="$name" :variant="$variant" />', ['name' => $name, 'variant' => $variant]));
                    $this->icons[$key] = str_starts_with($svg, '<svg') ? $svg : null;
                } catch (Throwable) {
                    $this->icons[$key] = null;
                }
            }

            if ($this->icons[$key] !== null) {
                $icons[$key] = $this->icons[$key];
            }
        }

        return $icons;
    }
}
