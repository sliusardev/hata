---
title: "Notifications"
description: Toasts after an action and notifications kept under the bell, from one object with Filament's names.
---

Hata tells an editor what happened in two ways: a **toast**, the card that slides in at the bottom of the screen after
a save and goes away by itself, and the **bell** in the admin's top bar, where a notification waits until it is read.
Both are made by one object, `Hata\Notifications\Notification`, with [Filament](https://filamentphp.com)'s names, so
the same few lines can show a toast, fill the bell, or both.

This guide follows the site of the [widgets guide](/hata/data/widgets/): quote requests (`QuoteRequest`, shown in the
admin by a `QuoteRequestResource`). The full reference is [Notifications](/hata/reference/notifications/).

## 1. A toast

```php
use Hata\Notifications\Notification;

Notification::make()
    ->title('Request accepted')
    ->body('The customer gets an email in a minute.')
    ->success()
    ->send();
```

`send()` works anywhere in a request: a Livewire action, a row action's handler, a controller that redirects. The
toast is kept in the session until a page or a Livewire response takes it to the browser, so it survives a redirect,
also `redirect(navigate: true)`. A toast that no page has shown after two minutes is dropped.

Two places have nothing to show it in. A queued job or an artisan command has no browser: send it to the bell with
`sendToDatabase($user)` (section 4) instead. And a method that a `wire:poll` calls never carries a toast itself: the
toast waits for the next request that is not a poll (a click, a save, the next page).

When a handler refuses (a caught exception), `Notification::refused($exception)->send()` is the danger toast with the
exception's message, and a generic "The action could not be completed." when the message is blank.

| Method | What it does |
|---|---|
| `title()`, `body()` | plain text, escaped |
| `success()`, `warning()`, `danger()`, `info()` | the icon and its colour |
| `icon('truck')`, `iconColor('primary')` | any Flux (heroicons) icon instead of the status's |
| `color('warning')` | a tinted card |
| `seconds(10)`, `duration(10000)`, `persistent()` | how long it stays (6 s by default); `persistent()` stays until closed |

Colours are `success`, `warning`, `danger`, `info`, `gray` and `primary` (the site's accent).

## 2. Actions on a toast

A toast may carry buttons or links, `Hata\Actions\Action`:

```php
use Hata\Actions\Action;
use Hata\Hata;

Notification::make()
    ->title('Request accepted')
    ->success()
    ->actions([
        Action::make('view')
            ->button()
            ->url(Hata::resources()->get('quote-requests')->getUrl('edit', ['record' => $request])),
        Action::make('undo')
            ->color('gray')
            ->dispatch('quote-request-undo', ['id' => $request->id])
            ->close(),
    ])
    ->send();
```

- `url($url, shouldOpenInNewTab: true)` makes a link; only `http(s)` addresses of any host or addresses on this site
  are taken (`javascript:` and the like are refused).
- `dispatch($event, $data)` fires a browser event on `window`. A Livewire component catches it with
  `#[On('quote-request-undo')]`, and Alpine with `@quote-request-undo.window`.
- `close()` closes the toast after the click.
- `label()` is the text, by default the name in words. `button()` and `link()` set the look (a link by default);
  `size('xs'|'sm'|'md')` the size.

## 3. A toast from JavaScript

```js
window.Hata.notify({ title: 'Copied', status: 'success' });
```

It takes the same fields as the PHP object's array (`title`, `body`, `status`, `icon`, `color`, `duration`,
`actions`), one object or a list. A status icon shows; another icon needs the server, so send that toast from PHP.

## 4. The bell

`sendToDatabase()` keeps the notification for each user under the bell:

```php
$managers = User::permission('quote-requests.edit')->get();

Notification::make()
    ->title('New quote request')
    ->body("{$request->name}, {$request->phone}")
    ->info()
    ->actions([
        Action::make('open')->button()->markAsRead()
            ->url(Hata::resources()->get('quote-requests')->getUrl('edit', ['record' => $request])),
    ])
    ->sendToDatabase($managers);
```

- The bell shows the number of unread notifications. Clicking it opens a panel with the newest 20 and a "Show more"
  button. Each notification can be marked as read or unread or deleted, and the heading has "Mark all as read" and
  "Clear".
- `markAsRead()` on an action marks the notification read when it is clicked; `markAsUnread()` the opposite.
- The text is stored as written, so write it in the recipient's language. With users who speak different languages,
  send one by one: `__('quotes.new', locale: $user->preferredLocale())`.
- The bell counts when a page loads (it does not poll the server). To show a notification at once to the user who
  caused it, pass `isEventDispatched: true`: `->sendToDatabase(auth()->user(), isEventDispatched: true)`.
- Need both? Call `send()` and `sendToDatabase()` on the same object.

The notifications go into Laravel's `notifications` table: `php artisan migrate` creates it when the site has none.
Read notifications are deleted after 30 days by a daily `hata:notifications-prune`. In `config/hata.php` change
`'notifications' => ['prune_read_after_days' => 90]`, or set `null` to keep them.

### Turning the bell on or off per panel

The admin panel has the bell. A panel of your own turns it on in its provider:

```php
$panel
    ->databaseNotifications()
    ->databaseNotificationsPolling('30s');   // optional: count again every 30 s; without it, only on page loads
```

A page costs one small query for the count. The list is read only while the panel is open.

## 5. Your own Laravel notification in the bell

When one notification should go by email and to the bell, keep your Laravel notification class and add the
`ShowsInHataBell` trait:

```php
use Hata\Notifications\Concerns\ShowsInHataBell;
use Hata\Notifications\Notification as HataNotification;
use Illuminate\Notifications\Notification;

class QuoteRequestReceived extends Notification
{
    use ShowsInHataBell;

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return HataNotification::make()->title('New quote request')->info()->getDatabaseMessage();
    }

    // toMail() as usual
}
```

Other database notifications of the site stay out of the bell: it shows only the rows of type `hata`.

## 6. Testing

```php
use Hata\Notifications\Notification;

it('accepts a request', function () {
    Livewire::test(QuoteRequestList::class)
        ->call('accept', $request->id)
        ->assertNotified('Request accepted');

    Notification::assertNotified(fn (array $toast) => $toast['status'] === 'success');
});
```

`assertNotified()` takes a title, a `Notification` (compared without its id), or a closure over the notification's
array; `assertNotNotified()` is the opposite. For the bell, Laravel's `Notification::fake()` and
`assertSentTo($user, \Hata\Notifications\DatabaseNotification::class)` work as for any notification.
