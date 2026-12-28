# Channels and deliveries

> Decision 125. Until v0.44.0 they belonged to the public forms ([inbox](inbox.md)). The guide for a site:
> `website/src/content/docs/data/public-forms.md`.

The ways messages leave the site (`Hata\Channels`): a connection is set up once in the admin, whoever has something to tell picks
it, and each sending is a row with its result. Nothing here knows what it tells of.

## Data

Models `Hata\Models\ChannelConnection` and `ChannelDelivery`, in the morph map as `channel_connection` and `channel_delivery`. The
migration `2026_12_24_000001_free_channels_from_forms` made them of `inbox_channels` and `inbox_deliveries`, with their rows, and renamed the
permissions `form-channels.*` to `channels.*`; the roles and users keep what they had, also where the new names existed.

- **`channel_connections`**: `name`, `type`, `is_active`, `settings` (encrypted JSON, hidden from arrays). A channel is a named
  connection set up once and used by any number of forms, or by none.
- **`channel_deliveries`**: `subject_type` and `subject_id` (the record it tells of, by its morph name), `outgoing` (the key of a message declared in code; null when
  the record says itself what is sent), `channel_id` (null when the channel is deleted), `channel_name`, `type`, `person` (see "People"), `target`
  (what the channel was at the time, so the row can be read without it),
  `status` (`DeliveryStatus`: `pending`, `sent`, `failed`), `attempts`, `next_attempt_at`, `response_code`, `error`,
  `sent_at`. `target` and `error` are cut to 500 characters (`ChannelDelivery::cut()`); `error` is a translation key or
  plain text, shown by `errorText()`.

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

A message declared in code ([outbox](outbox.md)) also gives `short`, which `text()` then is, with the link, and `letter`,
an email already drawn, which `EmailChannel` sends instead of its own.

A helper for a channel: `OutgoingRequest::make()` and `post()`: ten seconds, no redirects, "the server did not answer" without the address (it
may hold a token), and 429 as a failure with its wait.

**Secrets and their address.** A channel that implements `BindsSecrets` says what its secrets were given for
(`secretsAreFor()`) and which are in use (`secretsInUse()`). When the first changes, `ChannelConnection::mergeSettings()` keeps
no stored `password()` value: one in use must be typed again (a validation error on its field), the others are
deleted, so they cannot be sent to the new address by switching them on later. The webhook does this for its `url`.

**People.** A messenger's bot may write only to who wrote to it first. A channel that implements `SendsToPeople` says who did
(`findPeople(): FoundPeople`, a list of `Person` and the address to give out), and the admin has "Who gets messages" for it.
They are kept in the channel's `settings` (`ChannelConnection::people()`), since the messenger soon forgets them, found but **not
chosen**: a stranger who writes to the bot gets nothing until somebody ticks them. **Each one chosen gets a delivery of their own**
(`channel_deliveries.person`, the name in `target`), so a failure is repeated for them alone; `send()` finds the id in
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

`sendMessage` of the Bot API, link previews off, cut to 4096 UTF-16 units. A form's message goes as plain text without a
parse mode. One with a `short` text goes as HTML (`ChannelMessage::html()`: only `<b>` and `<code>`, the rest escaped) with
the link as a button; when Telegram answers 400, the same goes once more as plain text, so a button to a local address or
a mark costs no message. The token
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
| the job `Deliver` | `Deliveries::dispatch()` queues one for each delivery **after the response is sent** (`defer()`), on the queue its caller names (a form's: `hata.forms.queue`). With the `sync` queue it runs there, so under PHP-FPM the visitor does not wait for a mail server; the PHP process is busy until it is sent, and where the server cannot end the answer early (Apache's mod_php) the visitor waits too. A queue that is down costs nothing but a warning in the log |
| `hata:deliver` | every minute in Hata's schedule, never twice at once: `due()`, 50 of the oldest that are due, starting new ones for 50 seconds |
| "Send again" | `again()`: a failed one, one waiting for its next attempt, or one that is due and nobody took, starts anew and is sent within the request. One being sent or already sent is left alone, so a double click sends once |

- **The claim.** Before sending, one `UPDATE` counts the attempt and moves `next_attempt_at` two minutes on, where the row is
  `pending`, due, and still at the attempt that was read. Whoever changes no row does not send. While an attempt runs the
  row is `pending` with no `error`; a process killed in it leaves it so, and the command takes it after the two minutes.
  A channel that sends for longer than that may be sent twice.
- **While the mail is paused** ([security](security.md)) an `email` delivery is not claimed: it stays `pending` with the error "The mail is paused", no attempt
  counted and no `next_attempt_at`, until `hata:mail-release` makes it due again after the pause. "Send again" and "Send a test" say the same.
- **A failure** sets the next attempt after 1 minute, 5, 30, 120 and 720, or later when the other side asked for it (429,
  `Retry-After` or Telegram's `retry_after`; a day at most); the sixth is `failed`. One killed during the
  sixth is ended by the command as `failed` ("interrupted"), never sent a seventh time.
- **At once `failed`**, with the reason: the channel is switched off or deleted, its type is no longer registered, its
  settings cannot be read (`APP_KEY` changed), or the channel says the failure is final.
- The job has one try and a timeout of 60 seconds: the retries are the row's. For a delivery that is deleted, sent or
  not due it does nothing.
- Without cron nothing retries by itself.

`Deliverer::test(ChannelConnection)` sends a made-up message (number 0) with the channel's saved settings, on or off, and
stores nothing; it throws `DeliveryFailed`, whose `text()` is safe to show.

### What a delivery is about

Beside a form's message and a site's own records it may be a `SecurityEvent` (`security_event`): the notice of an attack ([security](security.md)); its rows are deleted with the event.

Any model may be told of: it implements `Deliverable` (`deliveries()`, `toChannelMessage()`) and uses the trait `HasDeliveries`.

```php
$deliveries = app(Deliveries::class);
$rows = $deliveries->rowsFor($channels);        // ChannelConnection models, before the transaction
$deliveries->store($record, $rows);             // with the record, in its transaction
$deliveries->dispatch($record, $queue);         // after it
```

- `storeWith($channels, $store)` does the first two when a channel may be deleted meanwhile: it reads the channels anew once, and at
  last stores the record without deliveries.
- `toChannelMessage()` is asked at every attempt, so "Send again" tells of the record as it is by then.
- **Deleting.** `HasDeliveries` deletes the deliveries when the model is deleted for good; a record in the trash keeps them, and
  they are still sent. What deletes rows past the model deletes their deliveries itself (`Messages::deleteDeliveries()` for a form's messages:
  the pruning, a form deleted with its messages). One left without its record is dropped at its next attempt.

## The admin

An item of the menu group `messaging` ([admin-menu](admin-menu.md)), the permissions `channels.view`, `create`, `edit`, `delete` (a test needs `edit`).

`ChannelResource`, `/admin/channels`: the name, the type, where to, on or off, how many forms and how many
templates use it. It has no form
pages (`getPages()` gives `false`); everything is in slide-overs.

- **"Add channel"** is one button with a menu of the registered types (`addEmail`, `addTelegram`, `addSlack`, `addWebhook`; a
  plugin's `acme-chat` is `addAcmeChat`), so many types take no room. The type cannot be changed later. The dialog is the name,
  the channel's `schema()` and a switch; a schema may not use the names `channel_name` and `channel_is_active`.
- **"Who gets messages"** (`people`, only for a `SendsToPeople` channel; needs `channels.edit`) opens by itself after such a channel
  is added: the bot's link to copy, and everyone who wrote to it with a checkbox. It asks the messenger when it opens and on "Refresh the list"; when
  that fails the known ones stay.
- **Edit** (the pencil in the row, the same dialog), **"Send a test"** and **Delete**, whose dialog says how many forms and
  templates use the channel; they stay. No bulk delete.
- **Secrets.** A `password()` field of the schema is never sent to the browser, neither in the page nor in Livewire's
  state. One left empty keeps what is stored, also when it is required, and its input says so: the typed values are merged into
  `settings` (`ChannelConnection::mergeSettings()`), with keys the schema does not know kept too. A channel's secrets belong in
  `password()` fields: any other field is shown to who may edit channels. For a new address see "Secrets and their address".
- Settings that cannot be read (`APP_KEY` changed) are said so in the list and in the dialog, which opens empty and
  replaces them; the page works, and so do the forms'. A channel of a type no longer registered shows its type and can only be
  deleted.

## Tests

`tests/Feature/Channels/DeliverableTest.php` (a record of the site's own), `tests/Feature/Database/FreeChannelsMigrationTest.php`,
`tests/Feature/Inbox/{DeliveryTest,EmailChannelTest,MessengerChannelsTest,WebhookChannelTest}.php`,
`tests/Feature/Admin/ChannelResourceTest.php`.
