# Forms: an address for any HTML form, its messages and channels — design

Date: 2026-12-22. Branch `forms` from main `5e8eec82`. Target: v0.33.0. Status: written for the owner's review. "Call"
marks the author's decision, open to correction.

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
minutes per IP), `retention_months` (default 12, null = keep), `notifies` (the bell, on), `last_number`, timestamps.

**`inbox_messages`**: `form_id` (cascade), `number` (unique in the form), `data` (JSON, as sent), `status` (`new`, `read`,
`archived`, `spam`), `note`, `page_url`, `user_agent`, `ip` (masked: IPv4 /24, IPv6 /48), `created_at`, `read_at`. Index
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
4. Rate limit per form and IP: 429. The full IP is used only as a hashed cache key and is never stored.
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
    public function send(Message $message, array $settings): Receipt;  // throws on failure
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
- A delivery is claimed by an atomic update before sending, so a job and the command never send it twice at once.

## Admin

Two core resources in the menu under "Forms", permissions `forms.{view,create,edit,delete}` for both. The `admin` role gets them;
`editor` is not given them by default, since messages are personal data (Call).

- **Messages** (`/admin/form-messages`): the first screen. Tabs New, All (without archive and spam), Archive, Spam; a
  filter by form; search in the text; bulk read, archive, delete. A row: who (the first filled field), contact, form,
  number, time; new ones bold.
- **A message:** its fields (email and phone as links, line breaks kept), note, where it came from, deliveries with their
  result and "Send again". Reply, archive, spam / not spam, delete. Opening a new one marks it read. "Not spam" makes it
  new and sends its deliveries.
- **Forms** (`/admin/forms`): name, address with a copy button, on or off, new and total. A form's page: settings,
  channels with "Send a test", and **an example of HTML to copy**, with `_gotcha` in it.
- The bell reaches users who may view forms. The menu's badge is the count of new messages, cached and cleared on change.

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

The IP is masked. `hata:forms-prune`, daily, deletes messages older than the form's `retention_months`, their deliveries with
them. The log never holds a message's text or a secret.

## Cost

Public pages: nothing, or one query on a page that calls `hata_form_url()`. A submission: at most five queries and one insert
of the deliveries. Admin pages outside the section: one cache read, for a user who may view forms.

## Tests

The address: each refusal above, a caught bot gets the same answer as a person, text comes back exactly as typed and is escaped in
the admin and the letter, two submissions at once get two numbers. Delivery: the message survives a failing channel, the
retry times, no double send, `sync` runs after the response, "Send again". Webhook: signature, private addresses (by name and by
redirect). Permissions on every action. A channel from a fixture plugin. Three databases before the release.

## Order of work

1. Tables, models, the address, spam checks, thank-you page.
2. Channels, deliveries, the two commands.
3. Admin: messages, forms, bell, badge. A browser pass with the owner.
4. The demo's contact form; `docs/specs/inbox.md`, the website guide, decision 125; final review, v0.33.0.

After it: the plugin API and the shop. The shop may offer these channels for a new order, by calling `Channel::send()` with a
message of its own; that is designed there, not here.

## Left to the builder

Class layout, column types, the look of the screens (to Hata's bar for client-facing UI), wording in English and Ukrainian.
