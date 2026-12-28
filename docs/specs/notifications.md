# Notifications

> Design and plan: `docs/superpowers/specs/2026-12-18-notifications-design.md` (v0.29.0).

One object, `Hata\Notifications\Notification`, with Filament's names, is shown as a toast now (`send()`), kept for
users under the bell (`sendToDatabase()`), or both. Hata draws
its own toast stack: icon, title, body, action buttons and a close button. Every toast in Hata goes through it
(PHP: `Notification::make()->title(…)->success()->send()`; JS: `window.Hata.notify()`); Flux's toast,
`Hata\Support\Toast` and `<x-hata::flash-toast>` are gone (v0.29.0, no alias). A toast of Hata's own has a title
only (what Flux's `text` was).

## The `Notification` object

A fluent value object, `Arrayable`.

| Method | Meaning |
|---|---|
| `make(?string $id = null)` | a new notification; the id defaults to a random ULID string |
| `refused(Throwable\|string\|null $reason = null)` | a danger notification titled with the exception's message (or the text), or `hata::notifications.refused` ("The action could not be completed.") when that is blank; every catch site that shows a refusal or failure uses it, so a blank message never trips `send()`'s check |
| `title(string\|Closure\|null)`, `body(string\|Closure\|null)` | plain text (escaped wherever it is drawn); a closure is evaluated by `toArray()` |
| `status(?string)`, `success()`, `warning()`, `danger()`, `info()` | the default icon and its colour |
| `icon(?string)`, `iconColor(?string)` | a Flux (heroicons) icon name, overriding the status's; its colour |
| `color(?string)` | a tinted card |
| `duration(int\|string $ms)`, `seconds(int\|float)`, `persistent()` | lifetime: a positive number of ms or `'persistent'` (stays until closed); default 6000 |
| `actions(array<Hata\Actions\Action>)` | buttons or links under the body |
| `send()` | show as a toast (below) |
| `sendToDatabase(Model\|iterable $users, bool $isEventDispatched = false)` | keep it for each user under the bell (below) |
| `getDatabaseMessage()` | the stored payload: the array plus `format: hata` |
| `toArray()`, `static fromArray(array)` | the transport form: `id`, `title`, `body`, `status`, `icon`, `iconColor`, `color`, `duration`, `actions` |
| getters | `getId()`, `getTitle()`, `getBody()`, `getStatus()`, `getIcon()`, `getIconColor()`, `getColor()`, `getDuration()`, `getActions()` |

Statuses: success `check-circle` green, warning `exclamation-triangle` amber, danger `x-circle` red, info
`information-circle` blue. Colours (`iconColor`, `color`): `success`, `warning`, `danger`, `info`, `gray`, `primary`
(the site's accent). `toArray()` resolves the status's icon and colour into `icon` and `iconColor`.

Refused (`InvalidArgumentException`, by `toArray()`): an icon that does not match `^[a-z0-9-]+$`, a status or colour
outside the lists. `duration()` refuses anything but a positive integer or `'persistent'`. `send()` refuses a
notification with neither title nor body (`LogicException`).

## Notification actions: `Hata\Actions\Action`

The one action class of every placement (v0.30.0, [admin-extensions](admin-extensions.md)); a notification's action
runs in the browser, so it takes only what is listed here (`problemIn(ActionPlace::Notification)`).

`Action::make(string $name)`, `label()` (default: the name in words), `icon()`, `color()` (the palette above),
`button()` / `link()` (default link), `size('xs'|'sm'|'md')` (default `sm`), `url(string|Closure, bool
$shouldOpenInNewTab = false)`, `openUrlInNewTab()`, `markAsRead()`, `markAsUnread()` (the bell only; a toast ignores
them), `close()` (closes the toast), `dispatch(string $event, array $data = [])` (a `CustomEvent` on `window` with
`$data` as its `detail`; the name matches `^[A-Za-z0-9_.:-]+$` and is never `hata-notify`, `Notification::EVENT`,
refused with an `InvalidArgumentException` and dropped by the browser's check), `toArray()`, `fromArray()`. In the bell, `close()`
closes the flyout, and `markAsRead()` / `markAsUnread()` mark the row (a same-tab link that also marks waits for the
mark before it leaves).

An address must be `http(s)://…`, `mailto:` or `tel:` (they open the visitor's own mail or phone app; allowed since
v0.30.0, where record actions run on the same `Action`), protocol-relative to this host (`//host/…`, the host of
`app.url` or of the request), or relative (`/x`, `x`, `?x`, `#x`). Anything else is refused with an
`InvalidArgumentException` when it is set, when a closure's result is turned into an array, and when it is read back
by `fromArray()`: `javascript:`, `data:`, another host without a scheme, and any address with a backslash, whitespace or control
character. The icon, colour, size and view are checked when the action is turned into an array. In the browser an
action's address is a plain link, never `wire:navigate`: it may be a file (an export's download) or a page outside
the panel.

## Sending a toast

`send()` pushes an entry `{token, notification, sentAt}` onto the session list `hata.notifications`
(`Notification::SESSION_KEY`); the token (a ULID) is new for every send, so the same notification (or the same id)
sent twice is two toasts. An entry sent more than 120 s ago (`ToastDelivery::MAX_AGE_SECONDS`) is dropped on the next
read, so a toast sent before a redirect to a page that draws none (the public site) does not turn up minutes later on
some admin page. `Hata\Notifications\ToastDelivery` takes the list to the browser as one `hata-notify`
event (`Notification::EVENT`) whose `detail` is `{notifications: [...], tokens: [...], icons: {'variant:name':
'<svg…>'}}`, `tokens` parallel to `notifications`:

- **Livewire update request**: Livewire's `response` hook pulls the list once per HTTP request (however many
  components were batched) and adds one dispatch to one component's effects, its carrier: the last component whose
  message the browser cannot drop. A message of polls only (`wire:poll`: a widget's, or the bell's when a panel opts in to polling) never carries: the
  browser cancels it, effects and all, when a user's action on that component starts while it is in flight; a
  `wire:model.live` sync (which a newer one may supersede) carries only when nothing better is in the request; a
  redirect with navigate is preferred. With no carrier the list stays in the session for the next request or page.
  So do not send a toast from a polled method: it waits for the next request that is not a poll (or the next page),
  and is dropped after 120 s.
  A component redirecting with `navigate: true` still gets it at once: the stack is persisted, so the toast stays through the navigation (a
  navigate redirect may land on a page Livewire prefetched before the save, which never sees the session). A
  redirect without navigate (a full page load) leaves the list in the session for that page.
- **Full page render**: `<x-hata::notifications.flash />`, a small non-persisted element in each layout, pulls the
  list and dispatches the event once Alpine has started. This covers plain HTTP redirects and Livewire redirects
  without navigate. **A `wire:navigate` request does not pull**: Livewire 4 sends its hover and mousedown prefetches
  with the same `X-Livewire-Navigate: 1` header as the navigation itself, so the server cannot tell a page that will
  be shown from one that may be dropped. On such a request the element shows the list but leaves it in the session,
  each entry stamped `peekedAt` (the first time); an entry peeked more than 60 s ago
  (`ToastDelivery::PEEK_SECONDS`) is dropped on the next read. The stack skips a delivery token it has already shown
  (kept for the browser tab in `sessionStorage`, the last 50), so the later pull draws nothing twice, and a dropped
  prefetch loses nothing. A notification's id is never a reason to skip, and a toast from JS has no token.
- **JS**: `window.Hata.notify(object | object[])` dispatches the event (`window.Hata` is created by `app.js`).

Every array is checked again on its way out (`fromArray()->toArray()`); one that no longer passes is dropped and
reported. The browser cannot draw a Flux icon by its name, so the event carries the SVG of each icon its
notifications (`outline`) and actions (`micro`) name, drawn by Flux on the server (memoized for the process). A name
Flux has no view for (`Flux::componentExists('icon.'.$name)`; `index` is Flux's delegating view, not an icon) is not
rendered at all and draws none: a failed render inside a page would flush the view factory's sections and stacks. The
four status icons are never sent (neither in the event nor in the bell's list): they are printed once as static markup
inside the persisted stack, which registers them on start for the toasts and the bell alike (the stack is in every
layout that draws the bell); a JS notification with another icon shows its status's icon, or none.

**The event's `icons` map is server-only.** The stack sets each SVG as markup, so only `ToastDelivery` fills it: an
action cannot dispatch `hata-notify`, and a site must not dispatch that event with data a user shaped (a site's own
`$this->dispatch('hata-notify', …)` is not checked).

## The toast stack

`<x-hata::notifications.toasts />` in the admin, account and sign-in layouts (`app/sidebar`, `app/header`, `focus`,
`auth/{card,simple,split}`), wrapped in `@persist('hata-notifications')`; Alpine component `hataToasts` in
`resources/js/notifications.js`. Each notification is drawn by `<x-hata::notifications.item />`, an Alpine template
over `notification` that the bell reuses, with the helpers of `notificationView` and the host's `dismiss()`.

- A manual popover at the bottom end (bottom right in LTR), so it sits in the top layer over modals; raised again
  for every new toast and after a navigation. Full width on mobile, `w-96` from `sm`.
- Newest at the bottom, at most 5 visible; a sixth sends the oldest away.
- Each toast: status icon, title, body, actions, close button. Hover or focus pauses its timer; `persistent()` has
  none.
- `role="region"` with `aria-live="polite"`; each toast `role="status"`, a danger one `role="alert"`.
- A card with a subtle border and shadow, tinted by `color()`; light and dark. Enter and leave transitions of at
  most 150 ms, none under `prefers-reduced-motion`.
- Title, body and labels are set with `x-text`; the only markup set is an icon's SVG from the server. The browser
  checks every value again (icon names, palette, action addresses as above, event names).
- **Known limitation:** a toast shown while a Flux modal is open is visible but inert (it cannot be closed, hovered or
  its action clicked) until the modal closes: the open `<dialog>` makes the rest of the page inert, the popover's top
  layer included. It matters for a `persistent()` toast and for the danger toast a relation manager's action modal
  sends while it stays open; a timed toast still goes away by itself.

Translations: `hata::notifications.region`, `hata::notifications.close`, `hata::notifications.refused`.

## Testing helpers

- `Notification::assertNotified(Notification|Closure|string|null $notification = null)`: some notification was sent in
  this test; with a string, one with that title; with a `Notification`, one with the same array except the id; with a
  closure, one whose array it answers true for (Hata's suite: `toastOf('danger', $title)` in `tests/Pest.php`).
  `Notification::assertNotNotified(...)` is the opposite. `send()` records into
  `Hata\Notifications\Testing\SentNotifications` only when the application runs unit tests.
- Livewire's `Testable` gets `assertNotified(...)` / `assertNotNotified(...)` (registered only when running unit
  tests): it looks at the last response's `hata-notify` dispatch and at the session list.

## Database notifications: the bell

Hata itself writes there of a new form message, a finished export, held letters about to be deleted, and an attack ([security](security.md)).

**Storage.** Laravel's `notifications` table (as `make:notifications-table` writes it). Hata's migration
`2026_12_18_000001_create_notifications_table` creates it only when the site has none; its `down()` does nothing (the
table may be the host's). The user model uses `Illuminate\Notifications\Notifiable` (the `hata:install` stub does).

**Sending.** `sendToDatabase($users)` (a model, a collection or an array of them) calls
`$user->notifyNow(new Hata\Notifications\DatabaseNotification($message))` for each: Laravel's notification on the
`database` channel only, synchronous (one insert per user), so Laravel's `Notification::fake()` and `assertSentTo()`
see it. The row's `type` is **`hata`** (`Notification::DATABASE_TYPE`, through Laravel's `databaseType()`), its `data`
the notification's array plus `"format": "hata"` (`getDatabaseMessage()`). A notification with neither title nor body
is refused (`LogicException`). With `isEventDispatched: true`, when the signed-in user is a recipient, the Livewire
response dispatches `hata-notifications-changed` (`DatabaseNotifications::CHANGED_EVENT`, on a toast's carrier, else
on any component, a poll too: a lost refresh only delays the count) and the bell counts again at once.

**Which rows are the bell's: `type = hata`, never a JSON query** (`data` is a text column; no database indexes a key in
it, and PostgreSQL cannot read one from text). The bell lists, counts and prunes by `type`, on Laravel's
`(notifiable_type, notifiable_id)` index; `format` is a marker for readers. The host's other database notifications
are neither listed, counted nor pruned.

**A site's own Laravel notification** (mail and bell from one class) uses the trait
`Hata\Notifications\Concerns\ShowsInHataBell` (`databaseType()` is `hata`) and returns
`Notification::make()->title(...)->getDatabaseMessage()` from `toDatabase()`.

**Language.** The text is stored ready: write it in the recipient's language
(`__('…', locale: $user->preferredLocale())`).

**The bell** (`Hata\Livewire\Notifications\DatabaseNotifications`, view `hata::notifications.database-notifications`)
is drawn once per page by the `app/sidebar` and `app/header` layouts when the chrome panel has
`->databaseNotifications()` ([panels](panels.md)); never by `focus` or the sign-in layouts. In the sidebar layout the
mobile header and the desktop top bar are one header (the start and end items desktop only, the user menu mobile
only), so one bell serves both: always the last item, after the site's `end` items (owner 2026-12-18: the bell is
always at the far end); the top bar shows whenever the bell is on. In the `topNavigation()` layout it sits after the top
bar items, before the user menu.

- A `bell` icon button with a badge of the unread count (`99+` above 99), none at zero.
- A render runs **one** query: the unread count of the user's `hata` rows. **Before the table exists** (a site updated
  without its migration run yet) a failing query (`QueryException`) never breaks the page: the bell shows no badge
  and an empty list, its methods change nothing, and the exception is reported once per request. No
  `Schema::hasTable()` check runs on the normal path. So Admin → Maintenance → Run migrations stays reachable
  ([maintenance](maintenance.md), "First deploy").
- **No polling by default** (owner 2026-12-18): the count is read when a page renders, a full load or a
  `wire:navigate` page alike (the bell is not persisted), after the user's own changes in the bell, and on
  `isEventDispatched: true` (which rides a request that already happens). A panel opts in with
  `->databaseNotificationsPolling('30s')` (Filament's name); then the root carries `wire:poll.<interval>` (no
  `keep-alive`: Livewire slows a background tab), and a poll is never a toast's carrier (above).
- Clicking opens a flyout (`flux:modal variant="flyout"`, `wire:model.self="open"`); only while it is open is the list
  read: newest first, 20 at a time (`PER_PAGE`), "Show more" adds 20 (`loadMore()`; `limit` is `#[Locked]`). The heading
  shows the unread count, and, once the list is read (not above the loading spinner), "Mark all as read" (while any is
  unread) and "Clear" (while the page holds rows, drawn or not: a row the list drops still counts, so the badge can
  always be cleared). An empty list shows "No notifications".
- Each row is drawn by **the shared item partial** (`<x-hata::notifications.item bell :unread>`, Alpine
  `hataBellItem`; the page's icons come once, in an element before the list, `hataBellIcons`; the browser's icon
  registry is reactive, so a row that "Show more" starts before its icon is registered draws it once it is): icon,
  title, body, actions, then the relative time (Carbon, the interface language) and the links
  "Mark as read" / "Mark as unread" and "Delete". An unread row has a dot and a tinted card (a notification with a
  `color()` keeps its tint). Rows are keyed by id and read state, so a change draws them anew. Every stored row is
  checked again as it is read (`fromArray()->toArray()`): one that no longer passes (an icon, a colour, an action
  address) is dropped and reported. Text reaches the browser as data (`@js`) set with `x-text`.

**Security.** Every method looks the row up among the signed-in user's own rows of type `hata`; any other id (another
user's, another type's, not a UUID) answers 404 and changes nothing. Mark-all and clear touch only those rows. The bell
is one of `Hata\Pages\BrowserCalls`' bases: the browser may call only `markAsRead`, `markAsUnread`,
`removeNotification`, `markAllNotificationsAsRead`, `clearNotifications` and `loadMore`.

**Pruning.** `hata:notifications-prune` (scheduled daily) deletes the `hata` rows read more than
`config('hata.notifications.prune_read_after_days')` days ago (default 30; null keeps them; anything but a whole number
of 0 or more, given as an integer or a string of digits, fails the command and deletes nothing: `true`, `30.0` and
`'1.5'` too). Unread rows are never pruned.

Translations: `hata::notifications.bell.*`.
