# Notifications

> Design and plan: `docs/superpowers/specs/2026-12-18-notifications-design.md` (v0.29.0). This spec covers the
> notification object, its actions and toasts; the bell (database notifications) is added with its release task.

One object, `Hata\Notifications\Notification`, with Filament's names, is shown as a toast now (`send()`). Hata draws
its own toast stack: icon, title, body, action buttons and a close button. Every toast in Hata goes through it
(PHP: `Notification::make()->title(…)->success()->send()`; JS: `window.Hata.notify()`); Flux's toast,
`Hata\Support\Toast` and `<x-hata::flash-toast>` are gone (v0.29.0, no alias). A toast of Hata's own has a title
only (what Flux's `text` was).

## The `Notification` object

A fluent value object, `Arrayable`.

| Method | Meaning |
|---|---|
| `make(?string $id = null)` | a new notification; the id defaults to a random ULID string |
| `title(string\|Closure\|null)`, `body(string\|Closure\|null)` | plain text (escaped wherever it is drawn); a closure is evaluated by `toArray()` |
| `status(?string)`, `success()`, `warning()`, `danger()`, `info()` | the default icon and its colour |
| `icon(?string)`, `iconColor(?string)` | a Flux (heroicons) icon name, overriding the status's; its colour |
| `color(?string)` | a tinted card |
| `duration(int\|string $ms)`, `seconds(int\|float)`, `persistent()` | lifetime: a positive number of ms or `'persistent'` (stays until closed); default 6000 |
| `actions(array<Hata\Actions\Action>)` | buttons or links under the body |
| `send()` | show as a toast (below) |
| `toArray()`, `static fromArray(array)` | the transport form: `id`, `title`, `body`, `status`, `icon`, `iconColor`, `color`, `duration`, `actions` |
| getters | `getId()`, `getTitle()`, `getBody()`, `getStatus()`, `getIcon()`, `getIconColor()`, `getColor()`, `getDuration()`, `getActions()` |

Statuses: success `check-circle` green, warning `exclamation-triangle` amber, danger `x-circle` red, info
`information-circle` blue. Colours (`iconColor`, `color`): `success`, `warning`, `danger`, `info`, `gray`, `primary`
(the site's accent). `toArray()` resolves the status's icon and colour into `icon` and `iconColor`.

Refused (`InvalidArgumentException`, by `toArray()`): an icon that does not match `^[a-z0-9-]+$`, a status or colour
outside the lists. `duration()` refuses anything but a positive integer or `'persistent'`. `send()` refuses a
notification with neither title nor body (`LogicException`).

## Notification actions: `Hata\Actions\Action`

The seed of the actions release's single action class; this release has only what a notification needs.
`Hata\Tables\Actions\Action` is untouched.

`Action::make(string $name)`, `label()` (default: the name in words), `icon()`, `color()` (the palette above),
`button()` / `link()` (default link), `size('xs'|'sm'|'md')` (default `sm`), `url(string|Closure, bool
$shouldOpenInNewTab = false)`, `openUrlInNewTab()`, `markAsRead()`, `markAsUnread()` (the bell only; a toast ignores
them), `close()` (closes the toast), `dispatch(string $event, array $data = [])` (a `CustomEvent` on `window` with
`$data` as its `detail`; the name matches `^[A-Za-z0-9_.:-]+$`), `toArray()`, `fromArray()`.

An address must be `http(s)://…`, protocol-relative to this host (`//host/…`, the host of `app.url` or of the
request), or relative (`/x`, `x`, `?x`, `#x`). Anything else is refused with an `InvalidArgumentException` when it is
set, when a closure's result is turned into an array, and when it is read back by `fromArray()`: `javascript:`,
`data:`, `mailto:`, another host without a scheme, and any address with a backslash, whitespace or control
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
  components were batched) and adds one dispatch to the last drawn component's effects. A component redirecting
  with `navigate: true` still gets it at once: the stack is persisted, so the toast stays through the navigation (a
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
notifications (`outline`) and actions (`micro`) name, drawn by Flux on the server (memoized for the process); an
unknown name draws none. The four status icons are printed once as static markup inside the persisted stack, which
reads them on start; a JS notification with another icon shows its status's icon, or none.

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

Translations: `hata::notifications.region`, `hata::notifications.close`.

## Testing helpers

- `Notification::assertNotified(Notification|Closure|string|null $notification = null)`: some notification was sent in
  this test; with a string, one with that title; with a `Notification`, one with the same array except the id; with a
  closure, one whose array it answers true for (Hata's suite: `toastOf('danger', $title)` in `tests/Pest.php`).
  `Notification::assertNotNotified(...)` is the opposite. `send()` records into
  `Hata\Notifications\Testing\SentNotifications` only when the application runs unit tests.
- Livewire's `Testable` gets `assertNotified(...)` / `assertNotNotified(...)` (registered only when running unit
  tests): it looks at the last response's `hata-notify` dispatch and at the session list.
