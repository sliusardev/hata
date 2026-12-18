<?php

namespace Hata\Actions\Concerns;

use Hata\Actions\Action;
use Hata\Forms\Form;
use Hata\Notifications\Notification;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;

/**
 * A notification's action as it travels: mark as read or unread, close, fire an event, and its array form (`toArray()`/`fromArray()`) with the checks on what it carries.
 *
 * @mixin Action
 */
trait CanBeSerialized
{
    protected bool $shouldMarkAsRead = false;

    protected bool $shouldMarkAsUnread = false;

    protected bool $shouldClose = false;

    protected ?string $event = null;

    /**
     * @var array<string, mixed>
     */
    protected array $eventData = [];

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
     * Fires a browser event on `window` when the action is clicked (a notification's). Never `hata-notify`
     * (`Notification::EVENT`): that event's `icons` map is markup the stack trusts, so only the server may fill it.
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

    /**
     * @return array{name: string, label: string, icon: ?string, color: ?string, view: string, size: string, url: ?string, shouldOpenUrlInNewTab: bool, shouldMarkAsRead: bool, shouldMarkAsUnread: bool, shouldClose: bool, event: ?string, eventData: array<string, mixed>}
     */
    public function toArray(): array
    {
        $icon = $this->getIcon();
        $view = $this->view ?? 'link';

        if ($icon !== null && preg_match('/\A[a-z0-9-]+\z/', $icon) !== 1) {
            throw new InvalidArgumentException("The action [{$this->name}] has the icon [{$icon}]: an icon is a Flux icon name (a-z, 0-9 and '-').");
        }

        self::assertIn($this->getColor(), self::COLORS, 'colour');
        self::assertIn($this->size, self::SIZES, 'size');
        self::assertIn($view, self::VIEWS, 'view');

        return [
            'name' => $this->name,
            'label' => $this->getLabel(),
            'icon' => $icon,
            'color' => $this->getColor(),
            'view' => $view,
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
        $action = (new static((string) ($data['name'] ?? 'action')))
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
        $refuse = fn (): InvalidArgumentException => new InvalidArgumentException("The address [{$url}] is not allowed in an action: use an http(s), mailto: or tel: address or a relative one.");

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

        if (preg_match('/\A([A-Za-z][A-Za-z0-9+.-]*):/', $url, $match) === 1 && ! in_array(strtolower($match[1]), ['http', 'https', 'mailto', 'tel'], true)) {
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
}
