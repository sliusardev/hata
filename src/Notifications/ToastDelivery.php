<?php

namespace Hata\Notifications;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Livewire\Features\SupportEvents\Event;
use Throwable;

/**
 * Takes the toasts waiting in the session (`Notification::SESSION_KEY`) to the browser, as one `hata-notify` event:
 *
 * - at the end of a Livewire update request (`intoLivewireResponse()`, Livewire's `response` hook): once per HTTP
 *   request however many components it batched, also when a component redirects with `navigate: true` (the stack is
 *   persisted, so the toast stays through the navigation); a redirect without navigate is a full page load, so the list
 *   stays in the session for that page;
 * - on a full page render (`forPage()`, the `<x-hata::notifications.flash>` element of the layouts). A `wire:navigate`
 *   request shows the list but leaves it in the session: Livewire sends its hover and mousedown prefetches with the
 *   same `X-Livewire-Navigate` header as the navigation itself, so the server cannot tell a page that will be shown
 *   from one that may be dropped. The stack skips an id it has already shown, so the later pull draws nothing twice.
 *
 * The event carries the icons its notifications and actions name, drawn here by Flux (`icons`: `variant:name` to SVG),
 * since the browser cannot draw a Flux icon by its name.
 */
class ToastDelivery
{
    /** @var array<string, ?string> */
    private array $icons = [];

    /**
     * The list in the session, taken out of it, each one checked again (one that no longer passes is dropped).
     *
     * @return list<array<string, mixed>>
     */
    public function pull(): array
    {
        return $this->checked(session()->pull(Notification::SESSION_KEY, []));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function peek(): array
    {
        return $this->checked(session()->get(Notification::SESSION_KEY, []));
    }

    /**
     * The event's detail for a full page render, or null when there is nothing to show.
     *
     * @return array{notifications: list<array<string, mixed>>, icons: array<string, string>}|null
     */
    public function forPage(Request $request): ?array
    {
        if (! app()->bound('session') || ! $request->hasSession()) {
            return null;
        }

        $notifications = $request->hasHeader('X-Livewire-Navigate') ? $this->peek() : $this->pull();

        return $notifications === [] ? null : $this->detail($notifications);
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

        $notifications = $this->pull();

        if ($notifications !== []) {
            $payload['components'][$last]['effects']['dispatches'][] = (new Event(Notification::EVENT, $this->detail($notifications)))->serialize();
        }

        return $payload;
    }

    /**
     * The icons of the four statuses, which the stack holds from its first render (for `Hata.notify()` in JS).
     *
     * @return array<string, string>
     */
    public function statusIcons(): array
    {
        return $this->iconsFor(array_map(fn (string $icon): string => 'outline:'.$icon, array_values(Notification::STATUSES)));
    }

    /**
     * @param  list<array<string, mixed>>  $notifications
     * @return array{notifications: list<array<string, mixed>>, icons: array<string, string>}
     */
    public function detail(array $notifications): array
    {
        $keys = [];

        foreach ($notifications as $notification) {
            if (is_string($notification['icon'] ?? null)) {
                $keys[] = 'outline:'.$notification['icon'];
            }

            foreach ($notification['actions'] ?? [] as $action) {
                if (is_string($action['icon'] ?? null)) {
                    $keys[] = 'micro:'.$action['icon'];
                }
            }
        }

        return ['notifications' => $notifications, 'icons' => $this->iconsFor(array_values(array_unique($keys)))];
    }

    /**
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

    /**
     * @return list<array<string, mixed>>
     */
    private function checked(mixed $list): array
    {
        $notifications = [];

        foreach (is_array($list) ? $list : [] as $notification) {
            try {
                $notifications[] = Notification::fromArray(is_array($notification) ? $notification : [])->toArray();
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $notifications;
    }
}
