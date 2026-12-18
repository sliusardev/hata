<?php

namespace Hata\Livewire\Notifications;

use Carbon\CarbonInterface;
use Hata\Notifications\Notification;
use Hata\Notifications\ToastDelivery;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * The bell (spec notifications): the signed-in user's database notifications of type `hata`, drawn once per page by
 * the `app/sidebar` and `app/header` layouts when the chrome panel has `->databaseNotifications()`. A render runs one
 * indexed count (unread, `type = hata`, this user); the list (20 at a time, newest first) is read only while the
 * flyout is open. Each method acts only on the user's own rows of type `hata`: any other id answers 404 and changes
 * nothing. The browser may call only the bell's actions (`Hata\Pages\BrowserCalls`).
 */
class DatabaseNotifications extends Component
{
    /** Refreshes the bell: dispatched for `sendToDatabase(…, isEventDispatched: true)` to the signed-in user. */
    public const string CHANGED_EVENT = 'hata-notifications-changed';

    public const int PER_PAGE = 20;

    /** The `wire:poll` interval (`30s`), or null for no polling; the panel's `getDatabaseNotificationsPollingInterval()`. */
    #[Locked]
    public ?string $pollingInterval = null;

    /** The flyout is open (the modal's `wire:model`): only then is the list read. */
    public bool $open = false;

    /** How many rows the list shows; "Show more" adds a page. */
    #[Locked]
    public int $limit = self::PER_PAGE;

    /**
     * @var array<string, string>
     */
    protected $listeners = [self::CHANGED_EVENT => '$refresh'];

    public function mount(?string $pollingInterval = '30s'): void
    {
        if ($pollingInterval !== null && preg_match('/\A[1-9]\d*(s|ms)\z/', $pollingInterval) !== 1) {
            throw new InvalidArgumentException("The bell polls every [{$pollingInterval}]: give seconds or milliseconds, as '30s', or null.");
        }

        $this->pollingInterval = $pollingInterval;
    }

    public function markAsRead(string $id): void
    {
        $this->row($id)->markAsRead();
    }

    public function markAsUnread(string $id): void
    {
        $this->row($id)->markAsUnread();
    }

    public function removeNotification(string $id): void
    {
        $this->row($id)->delete();
    }

    public function markAllNotificationsAsRead(): void
    {
        $this->rows()?->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function clearNotifications(): void
    {
        $this->rows()?->delete();
        $this->limit = self::PER_PAGE;
    }

    public function loadMore(): void
    {
        $this->limit += self::PER_PAGE;
    }

    public function render(): View
    {
        $rows = $this->rows();
        $unreadCount = $rows === null ? 0 : (clone $rows)->whereNull('read_at')->count();
        $items = [];
        $hasRows = false;
        $hasMore = false;
        $icons = [];

        if ($this->open && $rows !== null) {
            $page = $rows->latest()->orderByDesc('id')->limit($this->limit + 1)->get();
            // rows the list drops still count: Clear (and Mark all as read, by the count) must stay reachable for them
            $hasRows = $page->isNotEmpty();
            $hasMore = $page->count() > $this->limit;

            foreach ($page->take($this->limit) as $row) {
                $item = $this->item($row);

                if ($item !== null) {
                    $items[] = $item;
                }
            }

            $icons = app(ToastDelivery::class)->icons(array_column($items, 'notification'));
        }

        return view('hata::notifications.database-notifications', [
            'unreadCount' => $unreadCount,
            'badge' => $unreadCount > 99 ? '99+' : (string) $unreadCount,
            'items' => $items,
            'icons' => $icons,
            'hasRows' => $hasRows,
            'hasMore' => $hasMore,
        ]);
    }

    /**
     * A stored row as the item partial draws it, checked again as it is read back (an icon, a colour or an action
     * address that no longer passes drops the row and is reported); null for a row with neither title nor body.
     *
     * @return array{key: string, notification: array<string, mixed>, unread: bool, time: ?string}|null
     */
    private function item(DatabaseNotification $row): ?array
    {
        try {
            $data = $row->getAttribute('data');
            $notification = Notification::fromArray(is_array($data) ? $data : [])->toArray();
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        if (blank($notification['title']) && blank($notification['body'])) {
            return null;
        }

        $createdAt = $row->getAttribute('created_at');

        return [
            'key' => (string) $row->getKey(),
            'notification' => $notification,
            'unread' => $row->getAttribute('read_at') === null,
            'time' => $createdAt instanceof CarbonInterface ? $createdAt->diffForHumans() : null,
        ];
    }

    /**
     * The signed-in user's rows of type `hata` (on Laravel's `notifiable` index), or null without a user.
     *
     * @return Builder<DatabaseNotification>|null
     */
    private function rows(): ?Builder
    {
        $user = auth()->user();

        if (! $user instanceof Model) {
            return null;
        }

        return DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->where('type', Notification::DATABASE_TYPE);
    }

    /**
     * One of the user's own rows of type `hata`, or 404. An id that is not a UUID never reaches the query (PostgreSQL
     * refuses one on a `uuid` column).
     */
    private function row(string $id): DatabaseNotification
    {
        $rows = $this->rows();
        $row = $rows !== null && Str::isUuid($id) ? $rows->whereKey($id)->first() : null;

        if (! $row instanceof DatabaseNotification) {
            abort(404);
        }

        return $row;
    }
}
