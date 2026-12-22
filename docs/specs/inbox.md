# Forms and messages

> Design: `docs/superpowers/specs/2026-12-22-forms-design.md` (v0.33.0), decision 125. The guide for a site:
> `website/src/content/docs/data/public-forms.md`.

A public form is an address that goes into the `action` of any HTML form, on this site or another. What is sent is
stored as a message under the form's next number. The admin and the documentation say "Forms" and "Messages"; the code is
`Hata\Inbox` and the tables `inbox_*`, since `Hata\Forms` is the admin's form core ([forms](forms.md)). The channels are
`Hata\Channels`, on their own: nothing in them knows a form.

## Data

One migration, `2026_12_22_000001_create_inbox_tables`. Models `Hata\Models\Inbox{Form,Message,Channel,Delivery}`, in the
morph map as `inbox_form`, `inbox_message`, `inbox_channel`, `inbox_delivery`.

- **`inbox_forms`**: `name`; `code`, the address, 8 random characters of base62, unique, made when the form is created
  and drawn again while taken; `key` (nullable, unique, `InboxForm::KEY_PATTERN`), the name code relies on; `is_active`;
  `redirect_url`; `own_site_only` (true); `allowed_domains` (JSON list, read only when that is off; empty: anywhere); `rate_limit` (5); `notifies`; `last_number`.
  `code` and `last_number` are not fillable. A message does not touch the form's `updated_at`.
- **`inbox_messages`**: `form_id` (cascade), `number` (unique in the form), `data`, `status` (`MessageStatus`: `new`,
  `read`, `archived`, `spam`), `note`, `search_text`, `page_url` (the `Referer`, http or https only, cut to 2048), `locale` (the visitor's language, `VisitorLanguage`; null when
  the site has none that fits),
  `user_agent` (cut to 512), `ip` (masked), `created_at`, `read_at`; no `updated_at`. `data` is JSON in a **text**
  column, because MySQL's JSON type puts the keys in an order of its own and the order of the fields is shown.
  `search_text`, every value in lowercase, follows `data` when the model is saved (`HasSearchIndex` on that column).
  Indexes `(form_id, status,
  created_at)` and `(status, created_at)`, the second for lists and counts over every form.
- **`inbox_channels`**: `name`, `type`, `is_active`, `settings` (encrypted JSON, hidden from arrays). A channel is a named
  connection set up once and used by any number of forms, or by none.
- **`inbox_channel_form`**: `form_id`, `channel_id` (the primary key; both cascade): which forms use which channels
  (`InboxForm::channels()`, `InboxChannel::forms()`).
- **`inbox_deliveries`**: `message_id` (cascade), `channel_id` (null when the channel is deleted), `channel_name`, `type`, `person` (see "People"), `target`
  (what the channel was at the time, so the row can be read without it),
  `status` (`DeliveryStatus`: `pending`, `sent`, `failed`), `attempts`, `next_attempt_at`, `response_code`, `error`,
  `sent_at`. `target` and `error` are cut to 500 characters (`InboxDelivery::cut()`); `error` is a translation key or
  plain text, shown by `errorText()`.

Text is stored as it was typed and **escaped where it is shown**, never before storing.

## The address

`/<path>/{code}`, `path` from `hata.forms.path` (`f`): one segment of lowercase letters, digits and hyphens that is no
content language's code or prefix, nor the first segment of the admin's, Hata's or Laravel's own addresses, else the routes fail to register (`FormsPath`). `ReservedSlugs` takes the segment
from the routes, so no content can use it; a page already there keeps its own address (`/f`), while one directly under it
(`/f/x`) is hidden.

| Route | Answers |
|---|---|
| `POST /f/{code}` `form.receive` | takes a submission |
| `OPTIONS /f/{code}` `form.options` | the browser's question before a script on another site sends JSON: 204 |
| `GET /f/{code}` `form.show` | 405 with `Allow`; a route of its own, since the content wildcard would make it a 404 |
| `GET /f/{code}/thanks` `form.thanks` | the page after a message |

All without the `web` group: no session, no cookies, no CSRF token (`InboxController`). Laravel's global `TrimStrings` and
`ConvertEmptyStringsToNull` skip these addresses, so nothing typed is changed. A code's letter case counts on every
database.

## Receiving

`InboxController::store()` finds the form and hands the request to `ReceiveMessage::handle(InboxForm, Request):
InboxMessage`, which throws `SubmissionRefused` (`status`, `error`). In order:

| # | Check | Refusal |
|---|---|---|
| 1 | the form exists; it is on, and so are the site's forms (the feature `forms`, [features](features.md)) | 404 `not_found`; 410 `inactive` |
| 2 | unless `own_site_only` is off and `allowed_domains` empty: `Sec-Fetch-Site` is `same-origin`, or the host of `Origin`, else (none, or `null`) of `Referer`, is the site's own (the request's or that of `APP_URL`) or, with `own_site_only` off, in `allowed_domains`; `www.`, the port and the letter case do not count, an international name matches its ASCII form | 403 `domain` |
| 3 | the body (`Submission::fromRequest()`): 50 fields, 10 KB a value, 64 KB of names and values in all, two levels below a field (`a[b][c]`); a JSON body is an object | 413 `too_large`; 422 `invalid` |
| 4 | `rate_limit` messages of a visitor in ten minutes, then `hata.forms.max_per_minute` (120) of the form from everyone | 429 `rate_limited` |
| 5 | `_gotcha` filled in: not a refusal, see below | |
| 6 | something besides spaces is filled in | 422 `empty` |

- Only the body is read: the query string and files are ignored. Fields whose name starts with `_` are Hata's and are not
  stored or counted. A group of checkboxes (`days[]`) is one field.
- Text that is not valid UTF-8 is read as windows-1251. A script's number, boolean or null is stored as the text a
  browser's form would send (`5`, `true`, an empty string).
- **A visitor** of the limit is the IP address, of IPv6 its /64 network (`MaskedIp::visitor()`). It is `$request->ip()`, so
  behind a proxy or a CDN the host must set Laravel's trusted proxies: without them every visitor has the proxy's
  address and shares one limit; trusting a proxy that passes on a sender's own `X-Forwarded-For` lets the sender choose
  the address and have no limit. With a cache that is down nothing is counted: the message is taken, with a warning in the log.
- The visitor's IP is in the rate limiter's cache key as a keyed hash, and in the message masked (`MaskedIp`: IPv4 /24,
  IPv6 /48); in full it is stored nowhere.
- Storing is one transaction: `last_number` is counted up with an `UPDATE`, which locks the form's row to the end, and
  read back, so two submissions at once never get one number. The same transaction inserts a `pending` delivery for each
  active channel its form uses, all in one insert. The channels and their `target()` are read before it, so a plugin's code cannot
  cost the message: one that fails gives a delivery without a target. A channel deleted between the two makes the
  database refuse the insert: the message is stored again with the channels read anew, and if that fails too, without
  deliveries and with a warning in the log (`Deliveries::storeWith()`, also under "Not spam").
- **A caught bot** (`_gotcha`): the message is stored as `spam` and answered exactly as a real one, headers and
  number included, and makes no deliveries. `handle()` returns it like any other; the caller must not tell them apart in
  the answer.

**For the site's code**: the event `Hata\Events\FormMessageReceived` (`$message`), once for each message stored, after the
response is sent. A listener that throws is reported and costs nothing else. Not for a caught bot, nor on "Not spam".

**The answer.** A script (it accepts or sends JSON, or `Sec-Fetch-Mode` is not `navigate`) gets `{"ok": true, "number": 312}`
or `{"ok": false, "error": "rate_limited"}` with the status. A person gets a 303 to the form's `redirect_url`, else to
the thank-you page; a refusal is a page of its own (`hata::site.form-refused`) with the same status. A redirect address in
the request is ignored: it would make the site an open redirect.

**CORS.** An `Origin` that may send to the form is echoed in `Access-Control-Allow-Origin`, with a refusal too, so a script
can read why; any other gets no header. `Vary: Origin` on every answer of a form that exists; no
credentials.

## Channels

A channel is a class implementing `Hata\Channels\Channel`, made by the container:

```php
interface Channel
{
    public static function type(): string;                                   // 'discord', at most 64 characters
    public function label(): string;                                         // translated
    public function schema(): array;                                         // its settings, Hata's form fields
    public function target(array $settings): string;                         // what the admin shows, no secrets
    public function send(ChannelMessage $message, array $settings): Receipt; // throws on failure
}

Hata::channels()->add(DiscordChannel::class);   // a plugin, in its provider's boot()
```

**In a site** `php artisan hata:channel Discord` writes `app/Hata/Channels/DiscordChannel.php` (a working class to
change) and lists it in `hata.channels.classes`. Either way the type is then in "Add channel" by itself. The command
refuses a type that exists, and prints the config's lines when the file has another shape.

`Hata::channels()` (`Channels`) is a registry on the shared base ([admin-extensions](admin-extensions.md)) of
`ChannelEntry` (the type as the key, the class, the order); Hata's are `email` (10), `telegram` (20), `slack` (30) and
`webhook` (40). `types()` gives the types in order without loading their classes.
`channel($type)` gives the channel itself, or null. It is built when something first asks for it, so a public page pays
nothing.

`send()` throws `DeliveryFailed($reason, ?$responseCode, final: false)` to say why: the reason is a translation key (told
`:code`) or plain text, **is stored and shown, and holds nothing of the message and no token**; `final: true` means that
trying again cannot help; `retryAfter:` is how many seconds the other side asks to wait. Of any other exception only the class and the line are logged, since its text may hold a
secret, and the row says "something went wrong". `send()` should end within a minute. 

**What a channel gets** is a `ChannelMessage`, which says nothing of where it came from, so the same channels serve
whatever a module has to tell (a shop's order), not only forms: `title`, `fields` (name => text), `url` (in the admin), `pageUrl`, `replyTo`,
and for programs `event` and `payload`. `text(?int $max)` is all of it as plain text (the title, `name: value` lines, the
page, the link) in the site's default interface language; with `$max` the fields are cut between whole characters, the page is
left out when its address leaves them no room, and the link stays. It escapes nothing. A form's message makes its own with
`InboxMessage::toChannelMessage()` (`filledFields()` gives the filled in fields as text, a group as "a, b").

A helper for a channel: `OutgoingRequest::make()` and `post()`: ten seconds, no redirects, "the server did not answer" without the address (it
may hold a token), and 429 as a failure with its wait.

**Secrets and their address.** A channel that implements `BindsSecrets` says what its secrets were given for
(`secretsAreFor()`) and which are in use (`secretsInUse()`). When the first changes, `InboxChannel::mergeSettings()` keeps
no stored `password()` value: one in use must be typed again (a validation error on its field), the others are
deleted, so they cannot be sent to the new address by switching them on later. The webhook does this for its `url`.

**People.** A messenger's bot may write only to who wrote to it first. A channel that implements `SendsToPeople` says who did
(`findPeople(): FoundPeople`, a list of `Person` and the address to give out), and the admin has "Who gets messages" for it.
They are kept in the channel's `settings` (`InboxChannel::people()`), since the messenger soon forgets them, found but **not
chosen**: a stranger who writes to the bot gets nothing until somebody ticks them. **Each one chosen gets a delivery of their own**
(`inbox_deliveries.person`, the name in `target`), so a failure is repeated for them alone; `send()` finds the id in
`$settings['person']`. Who is no longer chosen when an attempt starts gets nothing. With nobody chosen there is one delivery, which fails and says
so.

### Email

`recipients` (a list; typed one a line, 20 at most). One letter to all of them, through the site's mail settings, in the
site's default interface language: subject "New message #312: <form>", the filled in fields as a table in HTML and as
text (`resources/views/mail/channel-message*.blade.php`), the page the form is on, Reply-To the first valid address among
the fields. A link to the message (`admin.form-messages.edit`; none in a test letter) is built
on `APP_URL`, since the host of the visitor's request is the visitor's to choose. When the mail server refuses, its code
is kept and its words are not: they may quote the letter.

### Telegram

`token` (a bot's, secret). There is no chat ID to look up: people open the bot and press Start, and are ticked in "Who gets
messages" (see "People"). `findPeople()` asks `getMe` for the bot's name and `getUpdates` for the latest hundred updates, of
which only the chat is read, never the words: a person, or a group or a channel the bot is in, which counts as one recipient. Who blocked the bot is
left out. Telegram keeps updates for a day and gives them to one taker: a bot that another service uses answers 409, which is
said.

`sendMessage` of the Bot API, as plain text without a parse mode, link previews off, cut to 4096 UTF-16 units. The token
is part of the address, so no error, log or exception text holds the address. Said and final: the token is wrong (401,
404), the recipient is not found, the bot may not write there (403), the group has a new ID. They are told by the
words of Telegram's answer, which its documentation does not list: other words give only the code, and are retried.

### Slack

`url`, an incoming webhook's address, which is itself the secret: a password field, `target` is `hooks.slack.com/…`. Only
`https://hooks.slack.com/services/…` is taken, when saving and again when sending. `&`, `<` and `>` are escaped and
`link_names` is not sent, so nothing a visitor writes becomes a mention or a disguised link. Cut to 4,000 characters, as
Slack advises. Said and final: the webhook is gone, the channel is in the archive, the workspace does not allow it.

**What records outgoing requests** on the host (Telescope, Sentry's breadcrumbs, Nightwatch) sees the whole address of a
request, and with it Telegram's token and Slack's webhook: hide `api.telegram.org` and `hooks.slack.com` there.

### Webhook

`url` (at most 2048 characters), `authorization` (`none`, `bearer`, `basic`) with `token` (4096) or `username` and `password`, `secret`. `POST` of JSON, 10
seconds, any 2xx is a success:

```json
{"event": "message.created", "form": {"code": "aB3dE6gH", "key": "contact", "name": "Contact"},
 "message": {"number": 312, "created_at": "2026-12-22T10:00:00+00:00", "page_url": "https://…", "locale": "uk", "data": {"name": "Оля"}}}
```

With a secret: `X-Hata-Timestamp` and `X-Hata-Signature`, the HMAC SHA-256 of `<timestamp>.<body>` in hex. A repeated
attempt sends the same `form.code` and `message.number`, by which a receiver tells it from a new message.

**Only public addresses** (`PublicHttpAddress`), checked when saving and again when sending:

- `http` or `https`, no user name or password in it. The host is a name, or an address in its plain form: decimal, octal,
  hex and short IPv4 forms are refused, also written in other Unicode digits.
- **Every** address of the name, A and AAAA (`HostResolver`), is in a public range. Of IPv6 only global unicast is
  taken, without 6to4 and Teredo, so no IPv4 address inside an IPv6 one passes (NAT64 included).
- The request connects to the checked address (`CURLOPT_RESOLVE`; it needs PHP's curl), past any proxy of the environment,
  and follows no redirect: a 3xx is a failure.

`hata.channels.allow_private_webhooks` lets private addresses through, for development.

`target()` shows the scheme, the host and the port, then `/…`: many services keep their token in the path.

## Deliveries

The row is the truth, not the queue's job. `Deliverer` sends, whoever asks:

| Who | How |
|---|---|
| the job `DeliverMessage` | `Deliveries::dispatch()` queues one for each delivery **after the response is sent** (`defer()`), on `hata.forms.queue`. With the `sync` queue it runs there, so under PHP-FPM the visitor does not wait for a mail server; the PHP process is busy until it is sent, and where the server cannot end the answer early (Apache's mod_php) the visitor waits too. A queue that is down costs nothing but a warning in the log |
| `hata:forms-deliver` | every minute in Hata's schedule, never twice at once: `due()`, 50 of the oldest that are due, starting new ones for 50 seconds |
| "Send again" | `again()`: a failed one, one waiting for its next attempt, or one that is due and nobody took, starts anew and is sent within the request. One being sent or already sent is left alone, so a double click sends once |

- **The claim.** Before sending, one `UPDATE` counts the attempt and moves `next_attempt_at` two minutes on, where the row is
  `pending`, due, and still at the attempt that was read. Whoever changes no row does not send. While an attempt runs the
  row is `pending` with no `error`; a process killed in it leaves it so, and the command takes it after the two minutes.
  A channel that sends for longer than that may be sent twice.
- **A failure** sets the next attempt after 1 minute, 5, 30, 120 and 720, or later when the other side asked for it (429,
  `Retry-After` or Telegram's `retry_after`; a day at most); the sixth is `failed`. One killed during the
  sixth is ended by the command as `failed` ("interrupted"), never sent a seventh time.
- **At once `failed`**, with the reason: the channel is switched off or deleted, its type is no longer registered, its
  settings cannot be read (`APP_KEY` changed), or the channel says the failure is final.
- The job has one try and a timeout of 60 seconds: the retries are the row's. For a delivery that is deleted, sent or
  not due it does nothing.
- Without cron nothing retries by itself.

`Deliverer::test(InboxChannel)` sends a made-up message (number 0) with the channel's saved settings, on or off, and
stores nothing; it throws `DeliveryFailed`, whose `text()` is safe to show. `Deliveries::release(InboxMessage)` is "Not
spam": `spam` becomes `new`, and the deliveries are made and sent unless the message had some before.

## The admin

Three core resources ([resources](resources.md)) in a menu group of their own, `forms` ([admin-menu](admin-menu.md)): "Forms",
"Messages" and "Channels". All are ordinary resources, so a module extends them on `resources.forms`,
`resources.form-messages` and `resources.form-channels`, and `relations.forms.messages` and `relations.form-messages.deliveries`.

| Permission | Lets |
|---|---|
| `forms.view`, `create`, `edit`, `delete` | the forms; with `create` or `edit`, picking a form's channels by name and type, without seeing their settings or address |
| `form-channels.view`, `create`, `edit`, `delete` | the channels, their targets among it; a test needs `edit` |
| `form-messages.view` | read messages and their deliveries (the channel's name and type, `target` and result, never a channel's settings); get them under the bell |
| `form-messages.edit` | mark, archive, spam and back, the note, "Send again" |
| `form-messages.delete` | delete messages, and a form that has some |
| `form-messages.export` | the messages in a file ([exports](exports.md), "Form messages") |

`admin` has them all, `editor` none. An existing site gets them as any new permission: `hata:permissions-sync` and
`RoleSeeder`. Every action checks its permission on the server, when it opens and when it runs.

### Messages

A message's page shows its fields, and beside them, in the tab JSON, the same as JSON in the order it was sent, to copy.

`FormMessageResource`, `/admin/form-messages`; nobody creates a message here (`can('create')` is false for a super admin too).

- **Tabs**, each with its count: New (the first), All (new and read), Archive, Spam. The newest first, 25 a page; a filter
  by form (`?filter[form]=<id>`); the search reads the text of every field, whatever the letter case.
- **A row:** who wrote (`InboxMessage::senderName()`, the first field that was filled in), the contact (the first valid
  address, else phone), the form, the number, the time. A new one is bold with a dot. On a phone the contact stands under
  the name.
- **Actions:** Archive and "Take out of the archive" (it becomes read), Spam and "Not spam" (`Deliveries::release()`), Delete;
  of many: Mark as read, Archive, Delete. The changes are `Hata\Inbox\Messages`: one `UPDATE` of the rows still in the status it
  starts from.
- **A message** is a page of the fields with their line breaks, a note for the admin, where it came from, and its
  deliveries (`DeliveriesRelationManager`) with "Send again" on one that failed, waits for a retry, or is due and was not taken (no worker and no cron, a killed process). The list follows "Not
  spam" at once (`hata-relations-refresh`); an empty one says whether the message was spam or the form had no channels. In the header: Reply
  (`mailto:` the first address), Archive, and in the "⋮" Spam and Delete.
- **Opening a new one marks it read**, with `read_at`, when the page opens (`beforeFill()`), not on its later requests. Only
  for a user with `form-messages.edit`: "read" is one mark for everyone, so who may only look leaves it new.
- What a visitor typed is escaped everywhere. A link is made only of a whole value that is a valid address, a phone, or an
  `http(s)` page (`Contacts::href()`); an address is encoded in `mailto:`, since a valid one may hold `?` and `&`.

While the feature `forms` is off, the lists and a form's page stay open under a notice that says so.

### Forms

**A form's page has two tabs** (`hasCombinedRelationManagerTabsWithContent()`, `ContentTabPosition::After`): Messages
(`MessagesRelationManager`: the messages' own list, tabs and actions, of this form alone, opening on All; its badge counts the
new ones; for who may view messages) and Edit, the settings with one field a row. A new form opens on Edit, where its
address is.

`FormResource`, `/admin/forms`: the name, the address with a copy button, on or off, the new and all messages. A form's page
holds the address, the settings, an example of HTML to copy (with `_gotcha`), the switches and the channels it uses.

- `key` against `KEY_PATTERN` and unique; `redirect_url` is `http(s)://` or a page of this site (`/thanks`; `//host` and
  `javascript:` are refused); "Only from this site" (`own_site_only`) is on in a new form; off, it shows `allowed_domains`, which, one a line, are stored as hosts (`https://www.example.com/a` becomes
  `example.com`), 50 at most; `rate_limit` 1 to 65535.
- Delete says how many messages go with the form. A form with messages is deleted only by who may delete messages. There is
  no bulk delete.
- **Channels**: a list of checkboxes, each with the channel's name and type ("switched off" beside one that is). Nothing of a
  channel's settings is read. With no channels in the site it says what they are for; a link opens their page for who may view it.

### Channels

`FormChannelResource`, `/admin/form-channels`: the name, the type, where to, on or off, how many forms use it. It has no form
pages (`getPages()` gives `false`); everything is in slide-overs.

- **"Add channel"** is one button with a menu of the registered types (`addEmail`, `addTelegram`, `addSlack`, `addWebhook`; a
  plugin's `acme-chat` is `addAcmeChat`), so many types take no room. The type cannot be changed later. The dialog is the name,
  the channel's `schema()` and a switch; a schema may not use the names `channel_name` and `channel_is_active`.
- **"Who gets messages"** (`people`, only for a `SendsToPeople` channel; needs `form-channels.edit`) opens by itself after such a channel
  is added: the bot's link to copy, and everyone who wrote to it with a checkbox. It asks the messenger when it opens and on "Refresh the list"; when
  that fails the known ones stay.
- **Edit** (the pencil in the row, the same dialog), **"Send a test"** and **Delete**, whose dialog says how many forms use the
  channel; the forms stay. No bulk delete.
- **Secrets.** A `password()` field of the schema is never sent to the browser, neither in the page nor in Livewire's
  state. One left empty keeps what is stored, also when it is required, and its input says so: the typed values are merged into
  `settings` (`InboxChannel::mergeSettings()`), with keys the schema does not know kept too. A channel's secrets belong in
  `password()` fields: any other field is shown to who may edit channels. For a new address see "Secrets and their address".
- Settings that cannot be read (`APP_KEY` changed) are said so in the list and in the dialog, which opens empty and
  replaces them; the page works, and so do the forms'. A channel of a type no longer registered shows its type and can only be
  deleted.

### The bell and the badge

- **The bell** ([notifications](notifications.md)): a new message is put under the bell of everyone who may view messages, super
  admins included (`MessageBell`, `UsersWithPermission`), after the response is sent, each in their own language. Not for spam, not
  when the form's `notifies` is off, not on "Not spam". It names the form and the number and nothing the visitor wrote,
  because a notification outlives the message. A failure is a warning in the log without the message.
- **The badge** of the menu item is the count of new messages (`Messages::newCount()`): one cache read, a query only after a
  change. Cleared once the change is committed: by the model's events (a message stored, its status changed, deleted; a form
  deleted) and by what goes past them (`Messages`, "Not spam", the pruning). A count that was read just before a change and
  cached just after it is wrong for ten minutes at most. A cache that is down costs no message; before the migrations have run
  there is no badge.

## Personal data

Nothing is deleted by itself on a new site. Site settings → Forms (`FormsSettingsPage`, [site settings](site-settings.md)): the
switch "Delete old messages" (`forms_prune`, off) and the number of months (`forms_retention_months`, 12; 1 to 120), one
setting for every form. `hata:forms-prune`, daily, deletes what is older, whatever its status, with its deliveries, 1,000 at a
time; off, it does nothing; with months out of range it deletes nothing and fails. The page shows how many the next run
deletes and says that it needs cron.

## The thank-you page

`theme::forms.thanks` (gets `$form`), else `hata::site.form-thanks` (`ThemeViews::formThanks()`, [themes](themes.md)).
`noindex` in the head and as `X-Robots-Tag`. The address has no language, so the page speaks that of the page the form is on:
the prefix of the `Referer` when it is this site (no prefix: the default language), else the first language of
`Accept-Language` that is on, else the default. The refusal page does the same.

## In a theme

`hata_form_url('contact')` (`src/Inbox/helpers.php`) gives the address by the form's `key`: the code differs between
databases, the key does not. An unknown key gives an empty string and one warning in the log per request; while the
feature `forms` is off ([features](features.md)) every key gives an empty string, so a theme shows its form inside
`@if ($action = hata_form_url('contact'))` or `@hataFeature('forms')`. The keys are read
once per request (`FormAddresses`, scoped), whatever the number of forms on the page.

```html
<form action="{{ hata_form_url('contact') }}" method="post">
    <input name="name" required>
    <textarea name="message"></textarea>
    <input name="_gotcha" tabindex="-1" autocomplete="off" hidden>
    <button>Send</button>
</form>
```

## Config

`hata.forms`: `path` (`f`), `max_per_minute` (120), `queue` (the queue of the deliveries' jobs, null: the default one),
`prune` (false) and `retention_months` (12), these two set in Site settings. `hata.channels`: `classes` (the site's own
`Channel` classes) and `allow_private_webhooks` (false).

## Cost

Public pages: nothing, or one query on a page that calls `hata_form_url()`. A submission: five queries (the form, its
channels, the number counted up and read, the message) and one insert of the deliveries, plus the cache store's own when
the cache is in the database; a caught bot four. One cache delete for the badge. After the response: one query and the push of a job for each delivery,
when there are any, and for the bell one query and an insert for each user who may view messages. An attempt: four or five queries. `hata:forms-deliver` with nothing due: one, by index.

In the admin, outside the section: one cache read, for a user who may view messages. The lists cost a fixed number of
queries: messages the page, its count, the tabs' counts (one query), the forms' names and the filter's; forms the page with its
two counts, and its count; channels the page with its count of forms, and its count. A form's Edit adds four small queries for
the channels to pick.

## Tests

`tests/Feature/Inbox/ReceiveTest.php` (storing, each refusal, domains and CORS, a caught bot, the redirect),
`ThanksPageTest.php` (languages, the theme's view), `FormAddressTest.php` (the helper, codes, hosts, the path),
`DeliveryTest.php` (the rows, after the response, retries, one send of two, the command, the job on a real queue, "Send
again", "Not spam", a test, the registry), `EmailChannelTest.php`, `WebhookChannelTest.php`, `MessengerChannelsTest.php` (Telegram, Slack, the text, the waits),
`tests/Feature/Admin/Inbox/{FormMessageResourceTest,FormResourceTest,FormChannelResourceTest,FormsSettingsPageTest}.php` (permissions and forged
actions, tabs, search, queries, reading, links and escaping, deliveries, the bell, the badge; the form's rules and the
channels it picks; the channels and their secrets; the settings), `tests/Feature/Console/{PruneFormMessagesTest,MakeFormChannelTest}.php`,
`tests/Unit/Inbox/{MaskedIpTest,PublicHttpAddressTest}.php`. No test needs DNS or the network: `HostResolver` is replaced
in the container (`Tests\Fixtures\Inbox\FakeHostResolver`).
