---
title: "Contact forms"
description: Take messages from any HTML form, read them in the admin, and pass them on by email, Telegram, Slack or a webhook.
---

A visitor writes to you through a form. In Hata you create that form in the admin, it gets an address, and you put the
address into the `action` of plain HTML. What is sent is stored first and passed on afterwards, so a mail server that is
down never costs you a message.

You write the HTML yourself: the fields, their names and the look are yours, on this site or on another one. The full
reference is [Forms and messages](/hata/reference/inbox/). For forms *inside* the admin see
[Forms and fields](/hata/data/forms/).

## 1. Create the form

Admin → Forms → Create. Give it a name and a key, for example `contact`. The key is what your code uses; the address
itself (`/f/aB3dE6gH`) is different in every database.

## 2. Put it on a page

```html
<form action="{{ hata_form_url('contact') }}" method="post">
    <label>Name <input name="name" required></label>
    <label>Email <input name="email" type="email" required></label>
    <label>Message <textarea name="message" required></textarea></label>
    <input name="_gotcha" tabindex="-1" autocomplete="off" hidden>
    <button>Send</button>
</form>
```

- No `@csrf`: the address takes messages from other sites and from cached pages too.
- Leave `_gotcha` in. People do not see it, simple bots fill it in, and their messages go to Spam.
- On another site or in a static page switch off "Only from this site" on the form's Edit tab, and use the full address: the form's page has it with a copy button, and an example.
- All forms of the site can be switched off at once in Admin → [Features](/hata/data/features/). The address is then empty, so
  put the form inside `@if (hata_form_url('contact')) … @endif`.
- Files are not taken. A form may have 50 fields, 10 KB in one (about 5,000 Cyrillic letters) and 64 KB in all.

After sending, the visitor sees the form's "Page after sending", or Hata's thank-you page. A theme draws its own in
`forms/thanks.blade.php`.

### Check for robots

With the keys of Cloudflare Turnstile in [Site security](/hata/data/security/), a form may ask for its check. Add `@hataBotCheck('contact')` before the button **first** (it prints nothing until the check is on), then switch
"Check for robots" on in the form's Edit tab. The other way round every message is refused. A form on another site takes the HTML from the example on the Edit tab, and its domain goes into the widget's list in Cloudflare.

An answer is good for one sending. After a refusal a form sent by a script calls `turnstile.reset()` before the next try.

### Tie messages to a record

On the page of a product or an article, a form can say what it is about. Add one line inside the form:

```html
<form action="{{ hata_form_url('reviews') }}" method="post">
    @hataFormRecord($record)
    …
</form>
```

and list the messages on the record, in its resource or content type:

```php
use Hata\Resources\RelationManagers\RecordMessagesRelationManager;

public function getRelations(): array
{
    return [RecordMessagesRelationManager::class];
}
```

The record's page in the admin gets a Messages tab, with what was sent from every translation of it, and each message links back to its record.
The field is signed, so a visitor cannot put another record in its place. A message whose record is deleted stays. Nothing is published by itself.

### From JavaScript

Send JSON, or accept it, and the answer is JSON as well:

```js
const response = await fetch(form.action, {
    method: 'POST',
    headers: { Accept: 'application/json' },
    body: new FormData(form),
});
const answer = await response.json(); // { ok: true, number: 312 } or { ok: false, error: 'rate_limited' }
```

## 3. Read the messages

A form opens on its own messages; Admin → Messages has those of every form, with a filter by form. New ones are counted in
the menu and come under the bell. A message can be answered, archived, marked as spam, given a note, or copied as JSON.

**Export** writes the messages to an Excel or CSV file: all that the open tab, the filter and the search show, or only the
ticked ones. When they are all of one form, each field of the form has its own column, so filter by form first. It needs the
permission to export messages, separate from reading them. More: [Exports to Excel](/hata/data/exports/).

## 4. Pass them on

Admin → Messages and channels → Channels → Add channel. A channel is set up once and used by any number of forms and
[messages](/hata/data/message-templates/): "Send a test" checks it, then
tick it on the form's Edit tab.

| Channel | What it needs |
|---|---|
| Email | the recipients; the site's mail settings send it, and Reply goes to the visitor |
| Telegram | a bot's token from @BotFather; people are then ticked in a list |
| Slack | the address of an incoming webhook |
| Webhook | an address on the public internet, and optionally a token or a password, and a secret to sign with |

Whoever edits forms picks channels by name. Seeing and changing a channel's settings is a permission of its own, and
tokens and passwords are stored encrypted and never shown again. If the site records its outgoing requests (Telescope,
Sentry, Nightwatch), hide `api.telegram.org` and `hooks.slack.com` there: the address itself holds the token.

### Telegram: who gets messages

1. In Telegram write `/newbot` to @BotFather and copy the token it gives.
2. Admin → Messages and channels → Channels → Add channel → Telegram: paste the token and save. "Who gets messages" opens.
3. Give people the bot's link from there. Each opens it and presses Start.
4. "Refresh the list", tick who gets messages, save.

Who presses Start later is added the same way: "Who gets messages" beside the channel. Telegram remembers them for a day, so open the
list within that time. Somebody unknown may find the bot and appear in the list too, but gets nothing until ticked.

### Slack

A webhook of Slack belongs to one channel of it, chosen when you create the webhook. Everyone in that channel sees the messages.

### Checking a webhook's signature

With a secret set, every request carries `X-Hata-Timestamp` and `X-Hata-Signature`:

```php
$expected = hash_hmac('sha256', $request->header('X-Hata-Timestamp').'.'.$request->getContent(), $secret);

abort_unless(hash_equals($expected, (string) $request->header('X-Hata-Signature')), 401);
```

Refuse an old timestamp as well. A repeated attempt has the same `form.code` and `message.number`.

## 5. A channel of your own

```bash
php artisan hata:channel Discord
```

writes `app/Hata/Channels/DiscordChannel.php`, a working class to change, and lists it in `config/hata.php`. Its
`schema()` is what the admin asks for, its `send()` passes the message on: `$message->text()` is all of it as plain text,
`title`, `fields` and `url` are its parts. The type is then in "Add channel". A package adds one with
`Hata::channels()->add(DiscordChannel::class)`.

### Your own code on a new message

```php
use Hata\Events\FormMessageReceived;

Event::listen(function (FormMessageReceived $event) {
    if ($event->message->form->key === 'contact') {
        Customer::firstOrCreate(['email' => $event->message->data['email']]);
    }
});
```

It runs after the visitor has the answer, once for each message, and never for a caught bot. `$event->message->locale` is the
language the visitor read the site in. Make a slow listener a queued one.

## 6. Cron and the queue

Everything works without them, with one difference: a message that could not be passed on is tried again only by cron.

- **Cron** (`php artisan schedule:run`, every minute) repeats failed deliveries, up to six attempts within about 15 hours,
  and deletes old messages when that is switched on in Site settings → Forms.
- **The queue.** With `QUEUE_CONNECTION=sync` a message is passed on right after the visitor gets the answer. With any
  other connection a worker has to run, or cron picks the messages up. Take a real queue for a busy form or a slow
  webhook: with `sync` the PHP process is busy until every channel has answered, and on a server without PHP-FPM the
  visitor waits as well.

## 7. Spam and personal data

A visitor may send five messages in ten minutes; change it on the form's Edit tab. A new form
takes messages only from pages of this site; switch "Only from this site" off to let in every site, or those you list. The
visitor's IP address is stored without its last part. Messages are kept until somebody deletes them, or for the number
of months chosen in Site settings → Forms.

**Behind Cloudflare, a load balancer or another proxy** set Laravel's
[trusted proxies](https://laravel.com/docs/requests#configuring-trusted-proxies) in `bootstrap/app.php`. Without them all
visitors seem to have the proxy's address and share one limit, so the sixth message in ten minutes is refused whoever sends
it. Trust the proxy's own addresses rather than `*`, unless the site can be reached only through it.

The check of the site stops other people's pages, not a script that lies about where it comes from: the limit and `_gotcha`
are for those. A request that names no page at all, as from `curl`, is refused too.
