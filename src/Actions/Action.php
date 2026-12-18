<?php

namespace Hata\Actions;

use Closure;
use Hata\Notifications\Notification;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * An action: a button or a link with Filament's names. In this release it is only what a notification needs (a toast
 * and, later, the bell): open a URL, close, mark as read or unread, or fire a browser event on `window`. The actions
 * release grows this class into the one action of every placement; `Hata\Tables\Actions\Action` merges into it then.
 *
 * Checks: an address given as a string is checked when it is set (`url()`, so also by `fromArray()`), and a closure's
 * address when it is turned into an array; the event name when it is set (`dispatch()`); the icon, colour, size and view
 * when it is turned into an array. So an action that reaches the session, the browser or a stored row never carries a
 * script address (`javascript:`, `data:`), markup in its icon, or a value outside its list.
 *
 * @implements Arrayable<string, mixed>
 */
class Action implements Arrayable
{
    public const array COLORS = ['primary', 'success', 'warning', 'danger', 'info', 'gray'];

    public const array SIZES = ['xs', 'sm', 'md'];

    public const array VIEWS = ['link', 'button'];

    protected ?string $label = null;

    protected ?string $icon = null;

    protected ?string $color = null;

    protected string $view = 'link';

    protected string $size = 'sm';

    protected string|Closure|null $url = null;

    protected bool $shouldOpenUrlInNewTab = false;

    protected bool $shouldMarkAsRead = false;

    protected bool $shouldMarkAsUnread = false;

    protected bool $shouldClose = false;

    protected ?string $event = null;

    /** @var array<string, mixed> */
    protected array $eventData = [];

    final public function __construct(protected string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    public function label(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function icon(?string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    public function color(?string $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function button(): static
    {
        $this->view = 'button';

        return $this;
    }

    public function link(): static
    {
        $this->view = 'link';

        return $this;
    }

    public function size(string $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function url(string|Closure|null $url, bool $shouldOpenInNewTab = false): static
    {
        $this->url = is_string($url) ? self::safeUrl($url) : $url;
        $this->shouldOpenUrlInNewTab = $shouldOpenInNewTab;

        return $this;
    }

    public function openUrlInNewTab(bool $condition = true): static
    {
        $this->shouldOpenUrlInNewTab = $condition;

        return $this;
    }

    /** Marks the notification as read (in the bell; a toast has no stored row and ignores it). */
    public function markAsRead(bool $condition = true): static
    {
        $this->shouldMarkAsRead = $condition;

        return $this;
    }

    /** Marks the notification as unread (in the bell; a toast ignores it). */
    public function markAsUnread(bool $condition = true): static
    {
        $this->shouldMarkAsUnread = $condition;

        return $this;
    }

    /** Closes the toast, or the bell's flyout. */
    public function close(bool $condition = true): static
    {
        $this->shouldClose = $condition;

        return $this;
    }

    /**
     * Fires a browser event on `window` when the action is clicked. Never `hata-notify` (`Notification::EVENT`): that
     * event's `icons` map is markup the stack trusts, so only the server may fill it.
     *
     * @param  array<string, mixed>  $data  the event's `detail`
     */
    public function dispatch(string $event, array $data = []): static
    {
        if (preg_match('/\A[A-Za-z0-9_.:-]+\z/', $event) !== 1) {
            throw new InvalidArgumentException("The action [{$this->name}] dispatches [{$event}]: an event name has only letters, digits, '_', '.', ':' and '-'.");
        }

        if ($event === Notification::EVENT) {
            throw new InvalidArgumentException("The action [{$this->name}] dispatches [{$event}]: that event is the toast stack's own, filled only by the server.");
        }

        $this->event = $event;
        $this->eventData = $data;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getLabel(): string
    {
        return $this->label ?? Str::of($this->name)->snake()->replace(['_', '-'], ' ')->ucfirst()->toString();
    }

    public function getUrl(): ?string
    {
        $url = $this->url instanceof Closure ? ($this->url)() : $this->url;

        return is_string($url) ? self::safeUrl($url) : null;
    }

    /**
     * @return array{name: string, label: string, icon: ?string, color: ?string, view: string, size: string, url: ?string, shouldOpenUrlInNewTab: bool, shouldMarkAsRead: bool, shouldMarkAsUnread: bool, shouldClose: bool, event: ?string, eventData: array<string, mixed>}
     */
    public function toArray(): array
    {
        if ($this->icon !== null && preg_match('/\A[a-z0-9-]+\z/', $this->icon) !== 1) {
            throw new InvalidArgumentException("The action [{$this->name}] has the icon [{$this->icon}]: an icon is a Flux icon name (a-z, 0-9 and '-').");
        }

        self::assertIn($this->color, self::COLORS, 'colour');
        self::assertIn($this->size, self::SIZES, 'size');
        self::assertIn($this->view, self::VIEWS, 'view');

        return [
            'name' => $this->name,
            'label' => $this->getLabel(),
            'icon' => $this->icon,
            'color' => $this->color,
            'view' => $this->view,
            'size' => $this->size,
            'url' => $this->getUrl(),
            'shouldOpenUrlInNewTab' => $this->shouldOpenUrlInNewTab,
            'shouldMarkAsRead' => $this->shouldMarkAsRead,
            'shouldMarkAsUnread' => $this->shouldMarkAsUnread,
            'shouldClose' => $this->shouldClose,
            'event' => $this->event,
            'eventData' => $this->eventData,
        ];
    }

    /**
     * An action from its array (a session list, an event, a stored row); its address is checked again.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): static
    {
        $action = static::make((string) ($data['name'] ?? 'action'))
            ->label(isset($data['label']) ? (string) $data['label'] : null)
            ->icon(isset($data['icon']) ? (string) $data['icon'] : null)
            ->color(isset($data['color']) ? (string) $data['color'] : null)
            ->size(isset($data['size']) ? (string) $data['size'] : 'sm')
            ->url(isset($data['url']) ? (string) $data['url'] : null, (bool) ($data['shouldOpenUrlInNewTab'] ?? false))
            ->markAsRead((bool) ($data['shouldMarkAsRead'] ?? false))
            ->markAsUnread((bool) ($data['shouldMarkAsUnread'] ?? false))
            ->close((bool) ($data['shouldClose'] ?? false));

        $action->view = isset($data['view']) ? (string) $data['view'] : 'link';

        if (isset($data['event'])) {
            $action->dispatch((string) $data['event'], is_array($data['eventData'] ?? null) ? $data['eventData'] : []);
        }

        return $action;
    }

    /**
     * The address when it is a web address (`http`, `https`), protocol-relative to this host, or relative; anything
     * else (`javascript:`, `data:`, `mailto:`, another host without a scheme, a backslash or a control character a
     * browser would strip or read as a slash) throws.
     */
    public static function safeUrl(string $url): string
    {
        $refuse = fn (): InvalidArgumentException => new InvalidArgumentException("The address [{$url}] is not allowed in an action: use an http(s) address or a relative one.");

        if ($url === '' || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            throw $refuse();
        }

        if (str_starts_with($url, '//')) {
            $host = parse_url('http:'.$url, PHP_URL_HOST);

            if (! is_string($host) || ! in_array(strtolower($host), self::ownHosts(), true)) {
                throw $refuse();
            }

            return $url;
        }

        if (preg_match('/\A([A-Za-z][A-Za-z0-9+.-]*):/', $url, $match) === 1 && ! in_array(strtolower($match[1]), ['http', 'https'], true)) {
            throw $refuse();
        }

        return $url;
    }

    /**
     * @return list<string>
     */
    private static function ownHosts(): array
    {
        $hosts = [parse_url((string) config('app.url'), PHP_URL_HOST)];

        if (app()->bound('request')) {
            $hosts[] = request()->getHost();
        }

        return array_values(array_unique(array_map(strtolower(...), array_filter($hosts, is_string(...)))));
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function assertIn(?string $value, array $allowed, string $what): void
    {
        if ($value !== null && ! in_array($value, $allowed, true)) {
            throw new InvalidArgumentException("An action has the {$what} [{$value}]: use one of ".implode(', ', $allowed).'.');
        }
    }
}
