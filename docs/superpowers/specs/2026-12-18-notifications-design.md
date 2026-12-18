# Notifications — design

Date: 2026-12-18. Status: approved by the owner and built in v0.29.0; the current behaviour is
[docs/specs/notifications.md](../../specs/notifications.md) (changed after this design: the bell does not poll by default
and is always the last item of the top bar). Release target v0.29.0 (minor: `Hata\Support\Toast`,
`<x-hata::flash-toast>` and Flux's toast group are removed with no alias).

## Intent

Today Hata has two ways to say something to the user, and neither of them lasts. `Hata\Support\Toast` writes a
toast to the session so it survives a redirect, and `<x-hata::flash-toast>` replays it through Flux's
`toast-show` event. About 64 other places call `Flux::toast()` directly, and one JS file calls `$flux.toast()`.
A Flux toast (free) has a heading, a text and a variant: no icon, no buttons, no "stay until closed". Nothing is
kept for later. A user who was not looking misses it, and a queued job has no one to tell.

The owner's roadmap (2026-12-17) asks for notifications on Filament's model, released before the actions release.
That release brings a queued `ExportAction` whose result reaches the user as a notification with a Download button.
The owner chose (2026-12-18):

1. **One object for everything**: `Notification::make()->title()->body()->success()` is shown as a toast now
   (`->send()`), kept for a user under a bell in the top bar (`->sendToDatabase($users)`), or both.
2. **Hata's own toast stack with actions**: Flux's toast is replaced by a small Hata component that draws the
   same notification as the bell does: icon, title, body and action buttons.
3. The remaining calls as proposed and approved: a minimal `Hata\Actions\Action` grown by the next release, the bell
   per panel with a flyout, polling every 30 s, Laravel's `notifications` table, pruning, text written in the
   recipient's language, no generator.

Owner's standing rules that apply: Filament's names where the meaning is the same (decision 94); the right structure
now, before real sites, with no shims; everything extendable from code; performance first; polished UI.

## Goals

1. `Hata\Notifications\Notification` with Filament's API: `make(?string $id)`, `title()`, `body()`, `icon()`,
   `iconColor()`, `color()`, `status()` with `success()`, `warning()`, `danger()`, `info()`, `duration(int $ms)`,
   `seconds()`, `persistent()`, `actions(array)`, `send()`, `sendToDatabase(Model|Collection|array $users)`,
   `getDatabaseMessage()`, `toArray()`, `fromArray()`.
2. **Toasts**: Hata's toast stack in every layout that had Flux's toast group (the 6 under
   `resources/views/layouts`: `app/sidebar`, `app/header`, `focus`, `auth/{card,simple,split}`), persisted across `wire:navigate`. Toasts show in the current request, in the next page
   after any redirect (Livewire or plain HTTP), and from JS.
3. **Database notifications**: a bell per panel, `->databaseNotifications()` and `->databaseNotificationsPolling()`,
   with an unread badge and a flyout list. In the list a user can mark one as read or unread, mark all as read,
   delete one, clear all, and run its actions.
4. **Notification actions** on `Hata\Actions\Action` (new, minimal, the seed of the next release).
5. Every `Toast::` and `Flux::toast()` / `$flux.toast()` call in Hata moves onto `Notification`, and Flux's toast is
   gone from Hata's views.
6. Testing helpers: `Notification::assertNotified()`, `assertNotNotified()`, and the Livewire testable macro
   `->assertNotified()`.
7. Pruning: read notifications older than a configured number of days are deleted daily.

## Non-goals

- Broadcasting (Echo, Reverb, Pusher). Polling only, until a real site asks.
- Hata's own database notifications. Hata sends none in this release. The first is the queued `ExportAction` in the
  actions release. The demo has examples.
- A notifications page or a notifications resource. The bell's flyout is the only place.
- Toasts on the public site. Themes draw their own.
- Email, Slack and the like: these are Laravel's own channels. A site's Laravel notification class may combine them
  with Hata's database format through `getDatabaseMessage()` (below).
- A `hata:notification` generator.
- Actions that run server code (a closure, a Livewire call) from a notification. Only URL actions plus the
  notification's own `markAsRead`, `markAsUnread`, `close` and a browser event (`dispatch`). Server-side actions come
  with the actions release.
- HTML or Markdown in `title` or `body`. Plain text only (escaped), see Security.

## Anti-goals

- **Any cost to a panel with the bell off**: no query, no component, no polling.
- **More than one query for the bell on a page render**: one indexed unread count. The list is loaded only when the
  flyout opens.
- **A leak through a forged request**: every bell call (read, unread, delete, clear, open an action) acts only on
  the signed-in user's own notifications. Another user's id answers 404 and changes nothing.
- **Script injection** through a notification's text, icon, color or action URL.
- **A lost toast**: a save that navigates (`saveAndGo`, `redirect(navigate: true)`) or a plain HTTP redirect still
  shows its toast on the page it lands on. `saveAndGo` keeps working as its docblock describes today
  (`InteractsWithForm::saveAndGo`).
- **Two delivery paths in Hata's code.** Every toast in Hata goes through `Notification`. No `Flux::toast` left.

## Approaches considered

- **A. Hata's own toast stack, one notification drawn the same in the toast and the bell (chosen by the owner).**
  One small Alpine component replaces Flux's toast. Full parity with Filament: icon, body, action buttons,
  persistent, duration. Cost: one component, a little CSS, and every `toast-show` test assertion rewritten.
- **B. Keep Flux's toast; actions only under the bell.** Cheaper, but a toast after a finished export could not carry
  Download, and the toast and the bell item would look different. Rejected by the owner.
- **C. Broadcast delivery now.** Needs a broadcast driver and Echo on every site, which costs more than it gives
  before a real site asks. Polling now, broadcasting later as an addition that keeps the same API.

## Design

### Part 1 — the `Notification` object

`Hata\Notifications\Notification` is a fluent value object, `Arrayable`, with Filament's method names:

| Method | Meaning |
|---|---|
| `make(?string $id = null)` | a new notification; the id defaults to a random ULID string |
| `title(string\|Closure\|null)` | the bold line |
| `body(string\|Closure\|null)` | the text under it |
| `status(string)`, `success()`, `warning()`, `danger()`, `info()` | sets the default icon and colour |
| `icon(?string)`, `iconColor(?string)` | a Flux icon name (heroicons), overrides the status icon; colour one of `success`, `warning`, `danger`, `info`, `gray`, `primary` |
| `color(?string)` | a tinted background, same palette |
| `duration(int\|string $ms)`, `seconds(int\|float)`, `persistent()` | toast lifetime; `persistent()` stays until closed; default 6000 ms |
| `actions(array<Action>)` | buttons under the body |
| `send()` | show as a toast (Part 2) |
| `sendToDatabase(Model\|iterable $users, bool $isEventDispatched = false)` | keep for each user (Part 4); `$isEventDispatched` refreshes the bell of a recipient who is the current user in this request |
| `getDatabaseMessage(): array` | the stored payload (with `format: hata`), for a site's own Laravel notification class |
| `toArray()`, `static fromArray(array)` | the transport form (session, event, database) |

The status palette and icons: success `check-circle` green, warning `exclamation-triangle` amber, danger `x-circle`
red, info `information-circle` blue. A notification with no title and no body is refused with a `LogicException` at
`send()` or `sendToDatabase()`.

Closures for `title`, `body` and the like are evaluated when the notification is turned into an array. Nothing with a
closure is ever stored or sent to the browser.

### Part 2 — sending a toast

`send()` pushes the notification's array onto the session key `hata.notifications` (a list). From there:

- **Livewire request.** A Livewire component hook runs at the end of each request. It pulls the list from the session
  and dispatches **one** browser event `hata-notify` carrying the whole list. That happens once per HTTP request, even
  with several batched component updates. It also happens **when the request redirects with `navigate: true`**: the
  stack is persisted, so the toast stays on screen through the navigation. A navigate redirect may land on a page
  Livewire prefetched before the save, which never sees the session (see `InteractsWithForm::saveAndGo`). Only a
  Livewire redirect *without* navigate (a full page load) leaves the list in the session for the next page.
- **Full page render.** A small, *non-persisted* element in each layout pulls the list and dispatches the same
  `hata-notify` event in the browser on load. This replaces `<x-hata::flash-toast>` and uses the same trick: the stack
  itself is `@persist`ed, so a `wire:navigate` landing reaches it by an event. It covers plain HTTP redirects
  (maintenance run, theme preview) and Livewire redirects without navigate. **A prefetch request does not pull**:
  a hover or mousedown prefetch of a `wire:navigate` link renders a full page that may never be shown. The builder
  finds how Livewire 4 marks a prefetch request and skips the pull for it, with a test.
- **JS.** `window.Hata.notify(object | object[])` dispatches `hata-notify`. It is used by `media-uploader.js`
  instead of `$flux.toast()`. `window.Hata` is created in `app.js` if absent and holds only `notify` for now.

The toast stack (`<x-hata::notifications.toasts>`, Alpine component in `resources/js/notifications.js`, wrapped in
`@persist('hata-notifications')`):

- Fixed at the bottom end (bottom right in LTR), above modals' z-index. On mobile it is full width at the bottom.
- Newest at the bottom, at most 5 visible. Older ones beyond 5 leave early.
- Each toast has the status icon, title, body, actions, and a close button. Hover or focus pauses its timer.
  `persistent()` has no timer.
- `aria-live="polite"` region, `role="status"`, danger with `role="alert"`.
- Light and dark mode on Hata's colour variables. Proportions and spacing in the polished admin style
  (owner's rule): a card with a subtle border and shadow, `w-96` max.
- Enter and leave transitions are short (≤150 ms) and respect `prefers-reduced-motion`.

### Part 3 — notification actions: `Hata\Actions\Action`

A new class, the seed of the next release's one `Action` for every placement. This release gives it only what a
notification needs. The next release grows this class; it does not replace it.

`Action::make(string $name)` with `label()`, `icon()`, `color()`, `button()` / `link()` (default: link),
`size()`, `url(string|Closure, bool $shouldOpenInNewTab = false)`, `openUrlInNewTab()`, `markAsRead()`,
`markAsUnread()`, `close()`, `dispatch(string $event, array $data = [])` (a browser event on `window`),
`toArray()`, `fromArray()`.

- `markAsRead()` and `markAsUnread()` act only in the bell (a toast has no stored row). In a toast they are ignored.
- `close()` closes the toast, or closes the flyout in the bell.
- A URL that is not `http(s)://…`, protocol-relative to this host, or a relative path is refused with an
  `InvalidArgumentException` (no `javascript:`, `data:`).
- `Hata\Tables\Actions\Action` is untouched in this release. The actions release merges it into this class.

### Part 4 — database notifications

**Storage.** Laravel's `notifications` table, as `php artisan make:notifications-table` creates it. Hata ships a new
migration `2026_12_18_000001_create_notifications_table.php` that creates it only when it does not exist. Its `down()`
does nothing (the table may be the host's), with a comment saying so. The host's `User` already uses `Notifiable`
(the `hata:install` stub and the workbench user do).

**Sending.** `sendToDatabase($users)` calls `$user->notifyNow(new Hata\Notifications\DatabaseNotification($array))`
for each user. That is Laravel's notification with `via() = ['database']` and `toDatabase()` returning the array. It
is synchronous: one insert per user, so the toast and the bell agree at once. The stored `data` is the notification's
array plus `"format": "hata"`. The row's `type` is the fixed string **`hata`**, set through Laravel's
`databaseType()`.

**Which rows are Hata's: `type = 'hata'`, not a JSON query.** Laravel's stub makes `data` a `text` column. On
PostgreSQL `data->format` does not work on `text`, and no database can index a key inside JSON in a text column. So
the bell lists, counts and prunes by `type = 'hata'`. The count runs on Laravel's `(notifiable_type, notifiable_id)`
index plus `read_at`, which is cheap: a user's rows are few. The `format` key in `data` stays as a marker for
readers.

**A site's own Laravel notification** (mail and bell from one class) may draw in the bell. It uses the trait
`Hata\Notifications\Concerns\ShowsInHataBell`, which sets `databaseType()` to `hata`. Its `toDatabase($notifiable)`
returns `Notification::make()->title(...)->getDatabaseMessage()`. Other database notifications of the host are left
alone, neither listed nor counted.

**Language.** The text is stored ready. Hata's own notifications (from the actions release on) are written in the
recipient's `preferredLocale()`. The spec tells a site to do the same (`__('…', locale: $user->preferredLocale())`).

**The bell.** A Livewire component `Hata\Livewire\Notifications\DatabaseNotifications`, drawn by the layout when the
chrome panel has `->databaseNotifications()`:

- Only in the `app/sidebar` and `app/header` layouts (not `focus`, not the auth layouts). Desktop: at the end of the top bar, before the site's `end` items. The top bar is shown when the bell is on, even
  with no registry items. Mobile: in the mobile header, next to the user dropdown. In the `topNavigation()` header
  layout: in the same place as the top bar items.
- The icon is `bell` with a badge of the unread count (`99+` above 99). With no unread, no badge.
- On render it runs one count query: unread, `type = hata`, this user. Nothing else until opened.
- `wire:poll.{interval}` on the count when polling is on. Livewire slows polling down in a background tab and we do
  not add `keep-alive`. `->databaseNotificationsPolling(null)` turns polling off (the count refreshes on page load
  and after the user's own actions).
- Clicking opens a flyout (`flux:modal variant="flyout"`, as the relation managers' modal). The flyout heading reads
  "Notifications" with the unread count, plus "Mark all as read" and "Clear". The list shows newest first, 20 at a
  time, with "Show more". An unread item has a dot and a tinted background. Each item is drawn by **the same
  partial as a toast** (icon, title, body, actions), with the relative time ("2 min ago", localized through Carbon)
  and a "⋮"-free pair of small links: "Mark as read/unread" and "Delete". An empty state shows an icon and the line
  "No notifications".
- `sendToDatabase(..., isEventDispatched: true)` to the current user during a Livewire request dispatches
  `hata-notifications-changed`, so the bell refreshes at once.

**Panel API** (`Hata\Panels\Panel`, Filament's names):
`databaseNotifications(bool $condition = true)`, `databaseNotificationsPolling(?string $interval = '30s')`,
`hasDatabaseNotifications()`, `getDatabaseNotificationsPollingInterval()`. `AdminPanelProvider` turns them on
(`30s`). The workbench's second panel leaves them off, so the suite proves the "off" path.

**Pruning.** The command `hata:notifications-prune` deletes `type = hata` rows read more than
`config('hata.notifications.prune_read_after_days')` days ago (default 30; `null` keeps them). It runs daily from
Hata's schedule, next to `hata:resources-prune-trash`. The published `config/hata.php` gets a `notifications` section
with that one key.

### Part 5 — moving Hata onto it

- Every `Toast::success/danger/flash`, `Flux::toast(...)` and `$flux.toast(...)` in `src/`, `resources/views`,
  `resources/js` becomes `Notification::make()->…->send()` (JS: `Hata.notify`). Heading becomes title, text becomes
  body when there is a heading, else title. The variant maps to the status.
- `Hata\Support\Toast`, `<x-hata::flash-toast>` and every `<flux:toast.group>` are removed. The docblock of
  `InteractsWithForm::saveAndGo` and the comment in `record-form.js` are updated.
- Tests: the 158 `toast-show` / `Toast::SESSION_KEY` assertions in 41 files move to `assertNotified(...)`. A shared
  test helper replaces `recordGoneToast()` and the like.

### Testing helpers

- `Notification::assertNotified(Notification|string|null $notification = null)`: some notification was sent in this
  test; with a string, one with that title; with a `Notification`, one with the same array except the id.
- `Notification::assertNotNotified(...)`, the same with the opposite meaning.
- The Livewire `Testable` macro `assertNotified(...)` / `assertNotNotified(...)`, registered by the service provider
  only when running unit tests (`app()->runningUnitTests()`). It looks at both the dispatched `hata-notify` event and
  the session list.
- For the database, Laravel's own `Notification::fake()` and `assertSentTo` work, and plain `assertDatabaseHas`
  works too.

### Security

- Title and body are text: escaped in Blade and set with `x-text` in Alpine, never `x-html`.
- An icon name matches `^[a-z0-9-]+$` and the colours come from a fixed list. Anything else is refused at
  `toArray()`.
- An action URL is validated as in Part 3, both when it is built and again when it is drawn from a stored row.
- Every bell method looks a row up as `auth()->user()->notifications()->whereKey($id)` and answers 404 when there is
  no such row. Mark-all and clear touch only the user's own `type = hata` rows.
- All bell methods are on `BrowserCalls` lists as relevant.

## Calls I made (for the owner to check)

1. The session key is `hata.notifications`, the browser event is `hata-notify`, and the JS API is
   `window.Hata.notify`.
2. Toasts sit at the bottom end, keep at most 5, and last 6 s by default.
3. The bell list shows 20 at a time and has a "Show more" link, not infinite scroll.
4. Only rows with `type = hata` are listed, counted or pruned (not a JSON query: works on all three databases on Laravel's index).
5. The migration's `down()` is a no-op.
6. `title` and `body` are plain text only.
7. A notification with neither title nor body is an error.
8. Release v0.29.0 (minor, breaking).
9. A Livewire redirect with `navigate: true` dispatches the toast at once (the stack is persisted); only a full-load
   redirect goes through the session, and a prefetch request never pulls the session list.
10. A site's own Laravel notification joins the bell through the trait `ShowsInHataBell` (`databaseType() = hata`).
11. The `focus` layout (crop page) gets the toast stack; the bell is only in the `app/sidebar` and `app/header` layouts.

## Constraints

PHP 8.4, Laravel 13, Livewire 4, Flux **free** (`flux:modal` flyout, `flux:button`, `flux:badge`; no Pro), Tailwind 4
via vite-plus, `dist/` committed and rebuilt. Translations in `resources/lang/{en,uk}` (`hata::notifications.*`).
Pest on Testbench; SQLite for task runs, the three databases before merge.

## What is left to the builder

How the Livewire end-of-request hook is wired (component hook or a middleware on Livewire's update route), as long as
it dispatches once per request and respects redirects. The exact Alpine structure of the shared item partial. Whether
the bell count and list are one component or a parent with a lazy child. The relative-time format details. Names of
private classes.

# Implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development. Steps use `- [ ]`.
> Implementers on Opus; every task review and the final review on Fable (owner 2026-12-16). Branch `notifications`
> off `main`. SDD ledger: `.superpowers/sdd/2026-12-18-notifications/progress.md`.

**Goal:** one `Notification` for toasts and the bell, Hata's own toast stack with actions, database notifications
with polling (v0.29.0).

**Architecture:** `Hata\Notifications\{Notification, DatabaseNotification}`, `Hata\Actions\Action`, session list plus
a Livewire end-of-request hook, then the `hata-notify` browser event, then the persisted Alpine stack. A Livewire bell
component per panel on Laravel's `notifications` table.

**Spec:** this document, above. Executors read the design first.

## Global constraints

- Filament's names (decision 94). No shims: `Toast`, `flash-toast` and the Flux toast group are removed outright.
- Flux free only. Every new translation key in `en` and `uk` (`TranslationParityTest`).
- Performance: with the bell off, no query, component or poll; with it on, one count per page and nothing else until
  opened.
- Tests: Pest, focused runs per task (own + nearest files), `vendor/bin/phpstan analyse <touched paths>`, Pint; the
  full suite only at the end. Never `pest --parallel`.
- Each task updates the specs it touches in the same commit (CLAUDE.md rule).
- After `npm run build`, run `php artisan vendor:publish --tag=hata-assets --force` in the demo.

## Review focus

1. A toast after `saveAndGo`, after `redirect(navigate: true)`, after a plain HTTP redirect (maintenance run, theme
   preview), and after a batched Livewire request with two components: each is shown exactly once. (Tasks 1, 2.)
2. Script injection through title, body, icon, colour or action URL, both as sent and as read back from a stored row.
   (Tasks 1, 3.)
3. A forged bell call with another user's notification id, or a row of a non-Hata format: 404, nothing changed.
   (Task 3.)
4. A panel without the bell: no query, no component, no `wire:poll` in the HTML. (Task 3.)
5. No `Flux::toast`, `$flux.toast`, `toast-show`, `Toast::` or `flux:toast` left in `src/`, `resources/` or
   `tests/`. (Task 2.)

## File map

- Create `src/Notifications/Notification.php`, `src/Notifications/DatabaseNotification.php`,
  `src/Notifications/Testing/…` (helpers as needed),
  `src/Actions/Action.php`, `src/Livewire/Notifications/DatabaseNotifications.php`,
  `src/Console/Commands/PruneNotificationsCommand.php`.
- Create `resources/views/components/notifications/{toasts,item,flash}.blade.php`,
  `resources/views/livewire/notifications/database-notifications.blade.php` (or the class's view),
  `resources/js/notifications.js`, `resources/lang/{en,uk}/notifications.php`,
  `database/migrations/2026_12_18_000001_create_notifications_table.php`.
- Modify the 6 layouts in `resources/views/layouts` (`app/{sidebar,header}`, `focus`, `auth/{card,simple,split}`), `resources/views/partials/admin/topbar.blade.php`
  and the mobile header, `resources/js/app.js`, `src/Panels/Panel.php`, `src/Panels/AdminPanelProvider.php`,
  `src/HataServiceProvider.php` (hook, macro, schedule, command), `config/hata.php`, `src/Pages/BrowserCalls.php`,
  `vite` inputs if a new chunk.
- Remove `src/Support/Toast.php`, `resources/views/components/flash-toast.blade.php`.
- Tests: `tests/Feature/Notifications/{NotificationTest,ToastDeliveryTest,ActionTest,DatabaseNotificationsTest,BellTest,BellSecurityTest,PruneTest,PanelOffTest}.php`;
  `tests/Browser/NotificationsTest.php` (a toast with an action after a navigate save; the bell flyout).

### Task 1: the object, the action, toast delivery and the stack (subagent, Opus)

**Files:** `Notification.php`, `Action.php`, the hook in `HataServiceProvider`, the testing helpers, `toasts`,
`item` and `flash` components, `notifications.js`, `app.js`, the 6 layouts (add Hata's stack *alongside* Flux's for
now), translations.

- [ ] Tests first: API and `toArray`/`fromArray` round trip; validation (icon, colour, URL, empty notification);
  delivery: no-redirect Livewire request dispatches one `hata-notify`, redirect leaves the session, full page render
  prints the flash element, batched request dispatches once; testing helpers.
- [ ] Implement; build `dist/`; republish in the demo.
- [ ] Spec: create `docs/specs/notifications.md` (toasts part); link it in CLAUDE.md.
- [ ] Commit.

### Task 2: move Hata onto it (subagent, Opus — the Task 1 implementer continues)

**Files:** every call site listed in Part 5, `media-uploader.js`, `InteractsWithForm.php` docblock, `record-form.js`
comment, the 6 layouts (remove Flux's group and `flash-toast`), `Toast.php` removed, the 41 test files.

- [ ] Rewrite call sites by the mapping in Part 5; rewrite test assertions to `assertNotified`.
- [ ] Grep check of Review focus 5 is empty.
- [ ] Focused tests of every touched test file; build `dist/`; commit.

### Task 3: database notifications and the bell (subagent, Opus, fresh)

**Files:** migration, `DatabaseNotification.php`, `sendToDatabase`/`getDatabaseMessage`, Panel API,
`AdminPanelProvider`, the bell component and view, layouts (top bar, mobile header, header layout), prune command,
schedule, `config/hata.php`, `BrowserCalls`, translations.

- [ ] Tests first: storing, format filtering, the count query count (exactly one on render, zero with the bell off),
  read/unread/delete/mark-all/clear, forged ids, polling attribute present/absent, event refresh, pruning, a site's own
  Laravel notification with `getDatabaseMessage()`.
- [ ] Implement; build `dist/`; republish in the demo; spec `notifications.md` (database part), `panels.md`
  (panel methods), `package.md` (schedule, config).
- [ ] Commit.

### Task 4: docs, demo, checks (me, inline)

- [ ] Decision 121 in `docs/decisions.md` and its line in CLAUDE.md; website guide page; `docs/specs/admin-extensions.md`
  if it mentions toasts.
- [ ] Demo: a resource row action and a dashboard button that send a toast with actions and a database notification;
  run the migration in the demo.
- [ ] Browser suite test; the three database suites in parallel; Pint, PHPStan.
- [ ] Browser pass in the demo; owner check; Fable final review; merge, push, tag v0.29.0 after the owner's yes.
