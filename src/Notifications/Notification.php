<?php

namespace Hata\Notifications;

use Closure;
use Hata\Actions\Action;
use Hata\Notifications\Testing\SentNotifications;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Throwable;

/**
 * A notification with Filament's names: shown as a toast (`send()`), kept for users under the bell (`sendToDatabase()`),
 * or both. Its array (`toArray()`, `fromArray()`) is the one transport form: the session list, the `hata-notify`
 * browser event and the stored row. Title and body are plain text, always escaped where they are drawn. Spec: notifications.
 *
 * @implements Arrayable<string, mixed>
 */
class Notification implements Arrayable
{
    /** The session list a toast waits in until a response delivers it: `{token, notification, sentAt, peekedAt?}` entries. */
    public const string SESSION_KEY = 'hata.notifications';

    /**
     * The browser event that shows toasts: `detail` is `{notifications: [...], tokens?: [...], icons?: {...}}`; `tokens`
     * (the server's sends) run parallel to `notifications`.
     */
    public const string EVENT = 'hata-notify';

    /** The `type` of every stored row the bell lists, counts and prunes (Laravel's `databaseType()`). */
    public const string DATABASE_TYPE = 'hata';

    /** The `format` key of a stored row's `data`: a marker for readers; the bell selects rows by `DATABASE_TYPE`. */
    public const string DATABASE_FORMAT = 'hata';

    public const int DEFAULT_DURATION = 6000;

    public const string PERSISTENT = 'persistent';

    /** Each status's default icon; its colour has the status's own name. */
    public const array STATUSES = [
        'success' => 'check-circle',
        'warning' => 'exclamation-triangle',
        'danger' => 'x-circle',
        'info' => 'information-circle',
    ];

    public const array COLORS = ['success', 'warning', 'danger', 'info', 'gray', 'primary'];

    protected string|Closure|null $title = null;

    protected string|Closure|null $body = null;

    protected ?string $status = null;

    protected ?string $icon = null;

    protected ?string $iconColor = null;

    protected ?string $color = null;

    protected int|string $duration = self::DEFAULT_DURATION;

    /** @var list<Action> */
    protected array $actions = [];

    final public function __construct(protected string $id) {}

    public static function make(?string $id = null): static
    {
        return new static($id ?? (string) Str::ulid());
    }

    /**
     * A danger notification for a refusal or a failure: its title is the exception's message (or the given text), or
     * the generic `hata::notifications.refused` line when that is blank, so a handled refusal never turns into a 500
     * through `send()`'s empty-notification check.
     */
    public static function refused(Throwable|string|null $reason = null): static
    {
        $title = $reason instanceof Throwable ? $reason->getMessage() : $reason;

        return static::make()->title(filled($title) ? $title : __('hata::notifications.refused'))->danger();
    }

    public function title(string|Closure|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function body(string|Closure|null $body): static
    {
        $this->body = $body;

        return $this;
    }

    /** Sets the default icon and its colour: `success`, `warning`, `danger` or `info`. */
    public function status(?string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function success(): static
    {
        return $this->status('success');
    }

    public function warning(): static
    {
        return $this->status('warning');
    }

    public function danger(): static
    {
        return $this->status('danger');
    }

    public function info(): static
    {
        return $this->status('info');
    }

    /** A Flux icon name (heroicons); overrides the status's icon. */
    public function icon(?string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    public function iconColor(?string $color): static
    {
        $this->iconColor = $color;

        return $this;
    }

    /** A tinted background, from the same palette. */
    public function color(?string $color): static
    {
        $this->color = $color;

        return $this;
    }

    /** The toast's lifetime in milliseconds, or `'persistent'` (stays until closed). */
    public function duration(int|string $duration): static
    {
        if ($duration !== self::PERSISTENT && (! is_int($duration) || $duration < 1)) {
            throw new InvalidArgumentException("A notification lasts a positive number of milliseconds or 'persistent', not [{$duration}].");
        }

        $this->duration = $duration;

        return $this;
    }

    public function seconds(int|float $seconds): static
    {
        return $this->duration((int) round($seconds * 1000));
    }

    /** Stays until closed. */
    public function persistent(): static
    {
        return $this->duration(self::PERSISTENT);
    }

    /**
     * @param  array<Action>  $actions  buttons or links under the body
     */
    public function actions(array $actions): static
    {
        $this->actions = array_values($actions);

        return $this;
    }

    /**
     * Shows it as a toast: onto the session list, which the end of a Livewire request or the next full page delivers.
     */
    public function send(): static
    {
        $array = $this->filledArray();

        // every send has its own delivery token: the browser skips a token it has shown, never a repeated id
        session()->push(self::SESSION_KEY, ['token' => (string) Str::ulid(), 'notification' => $array, 'sentAt' => now()->getTimestamp()]);

        if (app()->runningUnitTests()) {
            app(SentNotifications::class)->record($array);
        }

        return $this;
    }

    /**
     * Keeps it for each user under the bell: one synchronous insert per user, through Laravel's database channel
     * (`$user->notifyNow()`, so the user model uses `Notifiable`). With `$isEventDispatched`, when the signed-in user is
     * a recipient, the bell of this Livewire request's page refreshes at once (`hata-notifications-changed`).
     *
     * @param  Model|iterable<Model>  $users
     */
    public function sendToDatabase(Model|iterable $users, bool $isEventDispatched = false): static
    {
        $message = $this->getDatabaseMessage();
        $current = auth()->user();
        $refresh = false;

        foreach ($users instanceof Model ? [$users] : $users as $user) {
            if (! method_exists($user, 'notifyNow')) {
                throw new LogicException('A notification is kept for a user whose model uses Illuminate\Notifications\Notifiable, which ['.$user::class.'] does not.');
            }

            $user->notifyNow(new DatabaseNotification($message));

            $refresh = $refresh || ($current instanceof Model && $current->is($user));
        }

        if ($isEventDispatched && $refresh) {
            app(BellRefresh::class)->request();
        }

        return $this;
    }

    /**
     * The payload stored for the bell: the array with `format: hata`. A site's own Laravel notification returns it
     * from `toDatabase()` and uses `Concerns\ShowsInHataBell`.
     *
     * @return array<string, mixed>
     */
    public function getDatabaseMessage(): array
    {
        return [...$this->filledArray(), 'format' => self::DATABASE_FORMAT];
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return self::text($this->title);
    }

    public function getBody(): ?string
    {
        return self::text($this->body);
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function getIcon(): ?string
    {
        return $this->icon ?? ($this->status !== null ? self::STATUSES[$this->status] ?? null : null);
    }

    public function getIconColor(): ?string
    {
        return $this->iconColor ?? $this->status;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function getDuration(): int|string
    {
        return $this->duration;
    }

    /**
     * @return list<Action>
     */
    public function getActions(): array
    {
        return $this->actions;
    }

    /**
     * The transport form; closures are evaluated here. Throws on an icon that is not a plain Flux name, or a status or
     * colour outside the palette, so nothing unchecked reaches the browser.
     *
     * @return array{id: string, title: ?string, body: ?string, status: ?string, icon: ?string, iconColor: ?string, color: ?string, duration: int|string, actions: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        if ($this->status !== null && ! isset(self::STATUSES[$this->status])) {
            throw new InvalidArgumentException("A notification has the status [{$this->status}]: use one of ".implode(', ', array_keys(self::STATUSES)).'.');
        }

        $icon = $this->getIcon();

        if ($icon !== null && preg_match('/\A[a-z0-9-]+\z/', $icon) !== 1) {
            throw new InvalidArgumentException("A notification has the icon [{$icon}]: an icon is a Flux icon name (a-z, 0-9 and '-').");
        }

        foreach (['iconColor' => $this->getIconColor(), 'color' => $this->color] as $what => $color) {
            if ($color !== null && ! in_array($color, self::COLORS, true)) {
                throw new InvalidArgumentException("A notification has the {$what} [{$color}]: use one of ".implode(', ', self::COLORS).'.');
            }
        }

        return [
            'id' => $this->id,
            'title' => $this->getTitle(),
            'body' => $this->getBody(),
            'status' => $this->status,
            'icon' => $icon,
            'iconColor' => $this->getIconColor(),
            'color' => $this->color,
            'duration' => $this->duration,
            'actions' => array_map(fn (Action $action): array => $action->toArray(), $this->actions),
        ];
    }

    /**
     * A notification from its array (the session list, a stored row); everything is checked again when it is turned
     * back into an array.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): static
    {
        $notification = static::make(isset($data['id']) ? (string) $data['id'] : null)
            ->title(isset($data['title']) ? (string) $data['title'] : null)
            ->body(isset($data['body']) ? (string) $data['body'] : null)
            ->status(isset($data['status']) ? (string) $data['status'] : null)
            ->icon(isset($data['icon']) ? (string) $data['icon'] : null)
            ->iconColor(isset($data['iconColor']) ? (string) $data['iconColor'] : null)
            ->color(isset($data['color']) ? (string) $data['color'] : null)
            ->actions(array_map(
                fn (mixed $action): Action => Action::fromArray(is_array($action) ? $action : []),
                is_array($data['actions'] ?? null) ? array_values($data['actions']) : [],
            ));

        $duration = $data['duration'] ?? self::DEFAULT_DURATION;

        return $notification->duration(is_numeric($duration) ? (int) $duration : (string) $duration);
    }

    /**
     * Some notification was sent in this test: with a string, one with that title; with a notification, one with the
     * same array but its id; with a closure, one whose array it answers true for.
     *
     * @param  Notification|(Closure(array<string, mixed>): bool)|string|null  $notification
     */
    public static function assertNotified(Notification|Closure|string|null $notification = null): void
    {
        app(SentNotifications::class)->assertSent($notification);
    }

    /**
     * @param  Notification|(Closure(array<string, mixed>): bool)|string|null  $notification
     */
    public static function assertNotNotified(Notification|Closure|string|null $notification = null): void
    {
        app(SentNotifications::class)->assertNotSent($notification);
    }

    /**
     * @return array{id: string, title: ?string, body: ?string, status: ?string, icon: ?string, iconColor: ?string, color: ?string, duration: int|string, actions: list<array<string, mixed>>}
     */
    private function filledArray(): array
    {
        $array = $this->toArray();

        if (blank($array['title']) && blank($array['body'])) {
            throw new LogicException('A notification needs a title or a body.');
        }

        return $array;
    }

    private static function text(string|Closure|null $value): ?string
    {
        $value = $value instanceof Closure ? $value() : $value;

        return $value === null ? null : (string) $value;
    }
}
