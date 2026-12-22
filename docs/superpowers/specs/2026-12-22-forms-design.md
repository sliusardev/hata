# Forms: an address for any HTML form, its messages and channels — design and plan

Date: 2026-12-22. Branch `forms` from main `5e8eec82`. Target: v0.33.0. Status: **design approved by the
owner 2026-12-22**, with two changes (old messages are kept unless switched on; the load section). "Call"
marks the author's decision, open to correction.

> **Changed 2026-12-22, approved by the owner after seeing the admin.** Channels are no longer a form's own: they are named
> connections with a page and permissions of their own (`form-channels`), and a form picks them from a list. Telegram and
> Slack are built in beside email and webhook, and `hata:form-channel` writes a site's own type. A webhook's new address needs
> its secrets typed again. What is below about channels under a form, and Telegram as a non-goal, no longer holds;
> `docs/specs/inbox.md` describes what is built.

## Intent

Every site needs a contact form, and today each one writes its own controller, table and mail. In Hata an editor creates
a form in the admin and gets its address; the address goes into the `action` of any HTML form, on this site or another.
What is sent lands in that form's message history and goes on through the channels switched on for it.

**Goals**
- A working form in a minute: create, copy the example HTML, paste.
- A message is never lost: it is stored first and delivered after.
- Email and webhook from the start; another channel (Telegram, a CRM) is one class, from a site or a plugin.
- Works without JavaScript, and on a host without a queue worker or cron, as Hata promises (`docs/installing.md`).
- Costs nothing on public pages.

**Non-goals of v1** (the owner wants it minimal), each addable later without rework: rules, labels and order of fields,
files, auto-reply to the sender, Turnstile, a minimum fill time, CSV export (it comes with `ExportAction`), Telegram.

**Anti-goals:** a drag-and-drop builder; drawing the form for the theme; changing what the visitor typed; a public answer
that tells a bot it was caught.

## Approaches

1. **In Hata's core: chosen by the owner (2026-12-22).** Every site needs forms, and the shop can use the channels without
   a second package. The cost is four small tables in every site.
2. A separate package, the first plugin. Dropped: one more thing to install and update on every site.
3. Fields described in the admin, the form drawn by Hata. Dropped: a builder, which the owner does not want; markup is the
   theme's.

Prior art, the owner's own: a Symfony site (address, statuses, numbers, spam checks, masked IP, retention) and a Laravel
form service (webhooks with authorization and a log). Changed here: text is stored as typed and escaped when shown, not
escaped before storing; submissions by GET are refused; a failed delivery is retried.

## Names

`Hata\Forms` is already the admin's form core, so the feature's code is `Hata\Inbox`; tables are `inbox_*`. The admin and
the documentation say "Forms" and "Messages".

## Data

**`inbox_forms`**: `name`, `code` (8 characters base62, random, unique), `key` (nullable, unique, `contact`: a name code can
rely on), `is_active`, `redirect_url` (nullable), `allowed_domains` (JSON, empty = anywhere), `rate_limit` (default 5 per 10
minutes per IP), `notifies` (the bell, on), `last_number`, timestamps.

**`inbox_messages`**: `form_id` (cascade), `number` (unique in the form), `data` (JSON, as sent), `status` (`new`, `read`,
`archived`, `spam`), `note`, `search_text` (the values lowercased, for the search), `page_url`, `user_agent`, `ip` (masked: IPv4 /24, IPv6 /48), `created_at`, `read_at`. Index
on `(form_id, status, created_at)`.

**`inbox_channels`**: `form_id` (cascade), `type` (`email`, `webhook`, …), `is_active`, `settings` (encrypted JSON: a
webhook's tokens are in it).

**`inbox_deliveries`**: `message_id` (cascade), `channel_id` (nullable, `nullOnDelete`), `type`, `target` (for display, no
secrets), `status` (`pending`, `sent`, `failed`), `attempts`, `next_attempt_at`, `response_code`, `error` (cut to 500),
`sent_at`, timestamps.

## Receiving

`POST /f/{code}` (`hata.forms.path`, `f`), without the `web` middleware: no session, no cookies, no CSRF, since the form
may stand on another site. In order:

1. No such form: 404. Switched off: 410. Another method: 405.
2. Allowed domains, when set: the host of `Origin`, else of `Referer` (with or without `www.`), else 403. The site's own host
   always passes.
3. Limits: 50 fields, 10 KB a value, 64 KB in all, two levels of nesting: 413. Files are ignored.
4. Rate limit per form and IP, and a ceiling per form from everyone (`hata.forms.max_per_minute`, 120): 429. The full IP is used only as a hashed cache key and is never stored.
5. Fields starting with `_` are Hata's and not stored. `_gotcha` filled in: stored as `spam`, no delivery, **answered as a success**.
6. Nothing filled in at all: 422.
7. One transaction: the form's number (row locked), the message, a `pending` delivery for each active channel.
8. The answer. A page gets a 303 to `redirect_url`, else to `/f/{code}/thanks` (the theme's `forms.thanks`, else Hata's; `noindex`).
   `Accept: application/json` or `fetch` gets `{"ok": true, "number": 312}`, or `{"ok": false, "error": "rate_limited"}`.
   CORS answers only an allowed origin.

The redirect address comes from the admin only: one taken from the request would make the site an open redirect.

## Channels

```php
interface Channel
{
    public static function type(): string;                             // 'telegram'
    public function label(): string;
    public function schema(): array;                                   // its settings, Hata's form fields
    public function target(array $settings): string;                   // what the log shows
    public function send(InboxMessage $message, array $settings): Receipt;  // throws on failure
}
```

`Hata::channels()->add(TelegramChannel::class)`: a registry on `Hata\Support\Admin\Registry\Registry`, as the others.

- **Email:** recipients; subject "New message #312: <form>"; the fields as a table, HTML and text; a link to the message;
  Reply-To from the first valid email among the fields. Through the site's mail settings.
- **Webhook:** address, authorization (none, Bearer, Basic), an optional secret. `POST` JSON: `event`, `form` (`code`, `key`,
  `name`), `message` (`number`, `created_at`, `page_url`, `data`). With a secret: `X-Hata-Timestamp` and
  `X-Hata-Signature` (HMAC SHA-256 of `<timestamp>.<body>`). 10 seconds, no redirects, any 2xx is a success.
  **Private and local addresses are refused** when saving and again when sending, with the resolved address pinned, so the
  admin cannot be used to reach the server's own network. `hata.forms.allow_private_webhooks` opens it for development.

### Delivery without a worker

The delivery's row is the truth, not the queue's job.

- After the commit each delivery is dispatched as a job. When the site's queue is `sync`, it runs **after the response is
  sent**, so the visitor does not wait for a mail server.
- A failure sets `next_attempt_at`: after 1 minute, 5, 30, 2 hours, 12 hours; then `failed`.
- `hata:forms-deliver`, every minute in Hata's schedule, takes what is due (also what a killed process left `pending`). Without
  cron nothing retries by itself: the message shows "not sent", with **Send again**.
- A delivery is claimed by an atomic update before sending (the attempt is counted and `next_attempt_at` moved two minutes on, where
  the attempt number is still the one read), so a job and the command never send it twice at once.

## Admin

Two core resources in the menu under "Forms", each with its own permissions: `forms.{view,create,edit,delete}` for the forms and
their channels, `form-messages.{view,edit,delete}` for the messages, so a person may read messages without touching a
webhook. The `admin` role gets both; `editor` neither, since messages are personal data (Call).

- **Messages** (`/admin/form-messages`): the first screen. Tabs New, All (without archive and spam), Archive, Spam; a
  filter by form; search in the text; bulk read, archive, delete. A row: who (the first filled field), contact, form,
  number, time; new ones bold.
- **A message:** its fields (email and phone as links, line breaks kept), note, where it came from, deliveries with their
  result and "Send again". Reply, archive, spam / not spam, delete. Opening a new one marks it read. "Not spam" makes it
  new and sends its deliveries.
- **Forms** (`/admin/forms`): name, address with a copy button, on or off, new and total. A form's page: settings,
  channels with "Send a test", and **an example of HTML to copy**, with `_gotcha` in it.
- The bell reaches users who may view messages. The menu's badge is the count of new messages, cached and cleared on change.

## In a theme

`hata_form_url('contact')` gives the address by `key`. The code differs between a local database and the live one, the key does
not. An unknown key logs a warning once and gives an empty string. One query, kept for the request.

```html
<form action="{{ hata_form_url('contact') }}" method="post">
    <input name="name" required>
    <input name="email" type="email" required>
    <textarea name="message"></textarea>
    <input name="_gotcha" tabindex="-1" autocomplete="off" hidden>
    <button>Send</button>
</form>
```

## Personal data

The IP is masked. The log never holds a message's text or a secret.

**Deleting old messages is off by default** (owner, 2026-12-22). Site settings → **Forms** (`FormsSettingsPage`, `/admin/settings/forms`): a
switch "Delete old messages" (`forms_prune`, off) and the number of months (`forms_retention_months`, 12, used only when on), one
setting for every form. `hata:forms-prune`, daily, deletes what is older, deliveries with it; off, it does nothing. The page says that it
needs the scheduler (cron), and how many messages the next run would delete.

## Load

Owner, 2026-12-22: many messages must not bring the site down, and it must be possible to work through jobs.

**In v0.33.0:** deliveries are jobs already, on the site's queue as soon as it has a real one (`hata.forms.queue` names it); the ceiling per
form; no mail or HTTP during the visitor's request; `hata:forms-deliver` takes 50 at a time and never runs twice at once; pruning in
chunks of 1,000; lists by index, 25 a page.

**Later, a release of its own (Task 5):** receiving through the queue too, a digest instead of a letter per message in a burst, and a
measured load test.

## Cost

Public pages: nothing, or one query on a page that calls `hata_form_url()`. A submission: at most five queries and one insert
of the deliveries. Admin pages outside the section: one cache read, for a user who may view messages.

## Tests

The address: each refusal above, a caught bot gets the same answer as a person, text comes back exactly as typed and is escaped in
the admin and the letter, two submissions at once get two numbers. Delivery: the message survives a failing channel, the
retry times, no double send, `sync` runs after the response, "Send again". Webhook: signature, private addresses (by name and by
redirect). Permissions on every action. A channel from a fixture plugin. Three databases before the release.

## After it

The plugin API and the shop. The shop may offer these channels for a new order, by calling `Channel::send()` with a message of its own;
that is designed there, not here.

## Left to the builder

Class layout, column types, the look of the screens (to Hata's bar for client-facing UI), wording in English and Ukrainian.

---

# Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development, with the owner's rules: implementers on Opus,
> **no review per task**, one whole-branch review on Fable at the end. Tasks 1 to 3 go to one implementer in turn (each builds
> on the last), Task 4 is done inline. Steps use checkboxes.

**Goal:** a form created in the admin gives an address that stores what any HTML form sends and passes it on by email and webhook.

**Architecture:** a stateless controller hands the request to one action, `ReceiveMessage`, which stores the message and its pending
deliveries in a transaction. `Deliverer` claims and sends one delivery; a job, the scheduled command and "Send again" all call it. The
admin is two core resources and a settings page on Hata's own API.

**Tech stack:** as in `CLAUDE.md`; no new dependency.

## Global constraints

- PHP `^8.4`, Laravel `^13.48`, Livewire 4, Flux **free**; PHPStan level 7; Pint.
- SQLite, MySQL and PostgreSQL alike; no SQL of one database.
- Every line in `resources/lang/{en,uk}` in the same change (`TranslationParityTest`); commands' output in English.
- Hata never names a class of the site (`App\…`). A shipped migration is never edited.
- Text is stored as typed and escaped where it is shown.
- Each task runs its own test files and the nearest ones, on SQLite. The full suites run once, in Task 4.
- Spec sections are written in the task that builds them (`docs/specs/inbox.md`).

## Review focus

Inputs the spec implies and people will meet; each has its test in the task named.

1. Text that is not valid UTF-8 (an old page in windows-1251): stored readable or with replacement marks, never a 500. (Task 1)
2. A JSON body that is not an object (`"hi"`, `[]`, broken JSON): 422, not a 500. (Task 1)
3. Checkbox groups (`days[]`) and nested names: kept as lists, shown and mailed as "a, b". (Tasks 1, 2)
4. A channel switched off or deleted while its delivery waits: the delivery ends as `failed` with a reason, no endless retry. (Task 2)
5. A message deleted, or a form with thousands of messages opened, in the admin: a 404 page, not an error; a fixed number of queries. (Task 3)

## Files

| File | Holds |
|---|---|
| `database/migrations/2026_12_22_000001_create_inbox_tables.php` | the four tables |
| `src/Models/Inbox{Form,Message,Channel,Delivery}.php`, `src/Enums/{MessageStatus,DeliveryStatus}.php` | models, casts, relations |
| `src/Inbox/ReceiveMessage.php`, `Submission.php`, `SubmissionRefused.php`, `MaskedIp.php` | receiving |
| `src/Http/Controllers/InboxController.php` | `store`, `options`, `thanks` |
| `src/Inbox/helpers.php` | `hata_form_url()` (composer `autoload.files`) |
| `src/Inbox/Channels/{Channel,Channels,ChannelEntry,Receipt,EmailChannel,WebhookChannel}.php` | the registry and the two channels |
| `src/Inbox/{Deliverer,DeliverMessage,PublicHttpAddress}.php` | sending, the job, the SSRF guard |
| `src/Console/Commands/{DeliverFormMessages,PruneFormMessages}.php` | `hata:forms-deliver`, `hata:forms-prune` |
| `src/Resources/{FormResource,FormMessageResource}.php`, `src/Livewire/Admin/Settings/FormsSettingsPage.php` | the admin |
| `resources/views/site/form-thanks.blade.php`, `mail/form-message*.blade.php`, `partials/admin/inbox/*` | views |
| `config/hata.php` (`forms`), `config/internal/permissions.php`, `resources/lang/{en,uk}/inbox.php` | settings and words |

## Task 1: the address receives and stores

**Produces**

```php
final class ReceiveMessage { public function handle(InboxForm $form, Request $request): InboxMessage; } // throws SubmissionRefused
final class Submission { public static function fromRequest(Request $request): self; /** @var array<string, string|list<mixed>|array<string, mixed>> */ public readonly array $data; public readonly bool $trapped; }
final class SubmissionRefused extends RuntimeException { public function __construct(public readonly int $status, public readonly string $error); }
final class MaskedIp { public static function of(?string $ip): ?string; }
function hata_form_url(string $key): string;
```

Config `hata.forms`: `path` `'f'`, `max_per_minute` `120`, `queue` `null`, `allow_private_webhooks` `false`, `prune` `false`, `retention_months` `12`.
Routes: `form.receive` (POST), `form.options` (OPTIONS), `form.thanks` (GET `/f/{code}/thanks`), without `web`. A GET of `/f/{code}`
needs a route of its own that answers 405: the content wildcard is a GET fallback and would make it a 404.

- [ ] **1. Failing tests**, `tests/Feature/Inbox/ReceiveTest.php`, `tests/Unit/Inbox/MaskedIpTest.php`:
  - stored: `post("/f/{$form->code}", ['name' => 'Оля', 'message' => "a\n<b>"])` → 303 to `/f/{code}/thanks`; `data` is exactly what was sent; `number` 1, then 2; status `new`; no session cookie in the response
  - JSON: `postJson(...)` → 200 `{"ok":true,"number":1}`
  - refusals, status and `error`: unknown 404 `not_found`; off 410 `inactive`; GET 405; foreign `Origin` 403 `domain`; 51 fields, a value of 10,241 bytes, 65 KB in all, three levels 413 `too_large`; the sixth in 10 minutes 429 `rate_limited`; the 121st of a form in a minute from different IPs 429; nothing filled in 422 `empty`; `"hi"`, `[]`, `{` as JSON 422 `invalid`
  - `allowed_domains: ['example.com']` lets `https://www.example.com` in, and the site's own host
  - `_gotcha` filled in: the same status, headers and body as a real one; the message is `spam`; `_gotcha` and `_token` are not in `data`
  - `redirect_url` is used; `_redirect` from the request is ignored
  - CORS: an allowed origin is echoed with `Vary: Origin`; another gets no header
  - bytes `"\xcf\xf0\xe8"` do not give a 500; `days[]=1&days[]=2` stays `['1', '2']`
  - `MaskedIp`: `203.0.113.77` → `203.0.113.0`; `2001:db8:1:2::1` → `2001:db8:1::`; null → null; the full IP is in no column
  - `hata_form_url('contact')` is the address; unknown → `''` and one warning; twice on a page, one query
- [ ] **2. Run:** `vendor/bin/pest --compact tests/Feature/Inbox/ReceiveTest.php tests/Unit/Inbox` → fails, no table
- [ ] **3. Migration, models, enums, factories.** `code`: 8 of base62 through `random_int`, drawn again when taken; `key` as `[a-z0-9]+(-[a-z0-9]+)*`; models in Hata's morph map
- [ ] **4. `Submission`, `MaskedIp`, `ReceiveMessage`, the controller, routes, helper.** The number: `increment('last_number')` and a read inside the transaction, so the row is locked on every database. Checks in the spec's order
- [ ] **5. Thank-you page:** `theme::forms.thanks`, else `hata::site.form-thanks`; `noindex`; language from the `Referer`'s prefix when it is this site, else `Accept-Language`, else the default
- [ ] **6. Run** the same, and `tests/Feature/PublicSite` (reserved name `f`, no page can take it) → pass; phpstan on the touched files
- [ ] **7. Commit** `Forms: an address that stores what any HTML form sends`

## Task 2: channels and deliveries

**Consumes:** `ReceiveMessage`, the models. **Produces**

```php
interface Channel { /* as in "Channels" above */ }
final class Receipt { public function __construct(public readonly ?int $code = null); }
Hata::channels(): Channels;                       // Registry; add(class-string<Channel>|ChannelEntry), find(string $type): ?Channel
final class Deliverer { public function deliver(InboxDelivery $delivery): bool; public function again(InboxDelivery $delivery): void; public function due(int $limit = 50): int; }
final class DeliverMessage implements ShouldQueue { public function __construct(public int $deliveryId); }
final class PublicHttpAddress { public static function resolve(string $url): self; public string $host; public int $port; public string $ip; } // throws InvalidArgumentException
```

- [ ] **1. Failing tests**, `tests/Feature/Inbox/{DeliveryTest,EmailChannelTest,WebhookChannelTest}.php`, `tests/Unit/Inbox/PublicHttpAddressTest.php`:
  - a message makes one `pending` delivery per active channel; spam makes none
  - a channel that throws: the message is kept, `attempts` 1, `next_attempt_at` +1 minute; then +5, +30, +120, +720 minutes; the sixth failure is `failed`
  - queue `sync`: nothing is sent before the response ends (`dispatchAfterResponse`); a real queue: `DeliverMessage` pushed on `hata.forms.queue`
  - two `deliver()` of one delivery: one send (`Http::assertSentCount(1)`)
  - `due()` takes a `pending` one left by a killed process, 50 at most
  - channel off or deleted meanwhile: `failed`, `error` says so, no more attempts
  - email: recipients, subject `New message #1: Contact`, Reply-To the first valid email, `<b>` escaped, `days` as `1, 2`, text part present
  - webhook: the JSON of the spec; `X-Hata-Signature` equals `hash_hmac('sha256', $timestamp.'.'.$body, $secret)`; Bearer and Basic; a 500 and a 302 are failures, the 302 not followed; `error` holds no token
  - addresses refused: `http://127.0.0.1`, `http://10.0.0.5`, `http://169.254.169.254`, `http://[::1]`, `http://[::ffff:127.0.0.1]`, `http://100.64.0.1`, `ftp://x`, a name resolving to any of them; allowed with `allow_private_webhooks`
  - a fixture channel added by `Hata::channels()->add()` is delivered through
- [ ] **2. Run** `vendor/bin/pest --compact tests/Feature/Inbox tests/Unit/Inbox` → the new ones fail
- [ ] **3. The registry and `Hata::channels()`**, on `Support\Admin\Registry\Registry`; listed by `hata:admin`
- [ ] **4. `Deliverer`, the job, `hata:forms-deliver`** (every minute, `withoutOverlapping()`). The claim: `update … set attempts = attempts + 1, next_attempt_at = now + 2 min where id = ? and status = pending and attempts = <read>`, going on only when one row changed
- [ ] **5. `PublicHttpAddress`:** every address of the name must pass `FILTER_FLAG_GLOBAL_RANGE`; the send pins the checked one (`CURLOPT_RESOLVE`), `allow_redirects` false, 10 seconds
- [ ] **6. The two channels and the letter** (table layout, inline styles, HTML and text)
- [ ] **7. Run** the same → pass; phpstan on the touched files. **Commit** `Forms: email and webhook channels, stored deliveries with retries`

## Task 3: the admin and the settings

**Consumes:** everything above. **Produces:** `FormResource` (key `forms`), `FormMessageResource` (key `form-messages`), `FormsSettingsPage` (key `forms-settings`), `AdminMenuItem::$badge` (`?Closure(): int|string|null`, last argument, Filament's navigation badge).

- [ ] **1. Failing tests**, `tests/Feature/Admin/Inbox/{FormResourceTest,FormMessageResourceTest,FormsSettingsPageTest}.php`, `tests/Feature/Console/PruneFormMessagesTest.php`:
  - permissions: without `form-messages.view` 403 on the list and a message; with it alone, no access to forms; every action forged without its permission is refused; `editor` has neither group
  - tabs New, All, Archive, Spam hold what the design says; the form filter; search finds `Оля` typed as `оля`; 25 a page; the same number of queries for 1 and 25 rows
  - opening a new message marks it `read` with `read_at`; reopening changes nothing; a deleted one is a 404
  - `<script>` in a field is shown as text; `javascript:` never becomes a link
  - "Not spam": `new`, and its deliveries are made once; "Send again" on a `failed` one resets it and sends
  - channels: one action per registered type ("Add email", "Add webhook"), a row's edit and delete, "Send a test"; a stored token is never sent to the browser, an empty field keeps it
  - the example HTML holds the form's address and `_gotcha`
  - settings: `forms_prune` is **off** on a new site; months from 1 to 120, required only when on; the count shown
  - `hata:forms-prune`: off, deletes nothing whatever the age; on with 12, deletes 13 months old and keeps 11, deliveries with it, in chunks
  - the bell: users with `form-messages.view`, not for spam, not when `notifies` is off
  - the badge: the number of new ones, no query while cached, right after a change
- [ ] **2. Run** `vendor/bin/pest --compact tests/Feature/Admin/Inbox tests/Feature/Console/PruneFormMessagesTest.php` → fails
- [ ] **3. Search:** the `data` values lowercased in PHP into a plain `search_text` column filled on save (JSON holds Cyrillic escaped, and `LOWER` on SQLite knows only Latin); the column is in Task 1's migration
- [ ] **4. The resources**, registered after roles in `ResourcesServiceProvider`; permission groups; menu items (group `content`, "Messages" with the badge, "Forms" under it). Messages: `can('create')` is false; the form is a `Placeholder` view of the fields and a `Textarea` note
- [ ] **5. The settings page and `hata:forms-prune`** (daily): `forms_prune` → `hata.forms.prune` (bool), `forms_retention_months` → `hata.forms.retention_months` (int); order 55, after Email
- [ ] **6. Run** the same with `tests/Feature/Resources/ResourceKindTest.php`, `tests/Feature/Admin/AdminMenuTest.php`, `tests/Feature/Admin/Settings`, `tests/Feature/Localization` → pass; phpstan. **Commit** `Forms in the admin: messages, forms with channels, settings`
- [ ] **7. Browser pass** of the demo at phone and desktop width, then the owner looks; tests follow what they change

## Task 4: demo, documents, release (inline)

- [ ] The demo's contact page posts to `hata_form_url('contact')`; a real letter to the local mail catcher and a webhook to a local address (`allow_private_webhooks`)
- [ ] `docs/specs/inbox.md` finished, linked in `CLAUDE.md`; `package.md`, `site-settings.md`, `admin-menu.md` (the badge); a website guide "Forms"; `docs/installing.md`: what cron and a worker add; decision 125 with its index line
- [ ] Final whole-branch review on Fable, fixes
- [ ] `composer test`, and the MySQL and PostgreSQL suites beside it at the same time; the browser suite; `npm run build` when CSS or JS changed, `dist/` committed, the demo republished
- [ ] After the owner's yes: merge, push, tag `v0.33.0`

## Task 5: under load (later, not in v0.33.0)

Done when a site needs it, or before the first one with heavy traffic. Its own short design first; what is known now:

- [ ] **Measure first:** a script that sends 1,000 messages at 50 at a time to a local site on MySQL, and the time of the slowest 5%. The numbers decide what of the below is worth it
- [ ] **Receiving through the queue:** `hata.forms.receive` = `now` (default) or `queue`. With `queue` the checks stay in the request, the payload goes to a job that stores and numbers it; the JSON answer then has no `number`. Refused with the `sync` queue
- [ ] **A digest:** more than N messages of a form in 10 minutes send one letter with a list, not N letters; webhooks stay one each
- [ ] **A pace per channel** (letters a minute), so a mail provider does not block the site
- [ ] **Big histories:** the badge and tab counts stop at "999+", and the list pages without counting everything
- [ ] The guide: a worker under Supervisor, Redis for the queue and cache
