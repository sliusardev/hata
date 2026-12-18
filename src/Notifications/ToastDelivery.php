<?php

namespace Hata\Notifications;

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
     * Livewire's update response with one `hata-notify` dispatch added to its last drawn component, unless the list is
     * empty or a component leaves by a full page load.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function intoLivewireResponse(array $payload): array
    {
        if (! session()->has(Notification::SESSION_KEY) || ! is_array($payload['components'] ?? null)) {
            return $payload;
        }

        $last = null;

        foreach ($payload['components'] as $index => $component) {
            $effects = $component['effects'] ?? null;

            if (! is_array($effects)) {
                continue;
            }

            if (! empty($effects['redirect']) && empty($effects['redirectUsingNavigate'])) {
                return $payload;
            }

            $last = $index;
        }

        if ($last === null) {
            return $payload;
        }

        $entries = $this->pull();

        if ($entries !== []) {
            $payload['components'][$last]['effects']['dispatches'][] = (new Event(Notification::EVENT, $this->detail($entries)))->serialize();
        }

        return $payload;
    }

    /**
     * @param  list<array{token: string, notification: array<string, mixed>, sentAt?: int, peekedAt?: int}>  $entries
     * @return array{notifications: list<array<string, mixed>>, tokens: list<string>, icons: array<string, string>}
     */
    public function detail(array $entries): array
    {
        $keys = [];

        foreach ($entries as $entry) {
            if (is_string($entry['notification']['icon'] ?? null)) {
                $keys[] = 'outline:'.$entry['notification']['icon'];
            }

            foreach ($entry['notification']['actions'] ?? [] as $action) {
                if (is_string($action['icon'] ?? null)) {
                    $keys[] = 'micro:'.$action['icon'];
                }
            }
        }

        return [
            'notifications' => array_column($entries, 'notification'),
            'tokens' => array_column($entries, 'token'),
            'icons' => $this->iconsFor(array_values(array_unique($keys))),
        ];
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
     * Memoized for the life of the process (an Octane or queue worker keeps them; under FPM it is one request).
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
