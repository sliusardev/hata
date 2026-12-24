# Outgoing messages

> Since v0.44.0. Design: `docs/superpowers/specs/2026-12-24-message-templates-design.md`. The admin for them is not built yet.

What the site writes to its team and its customers when something happens (`Hata\Outbox`). Code declares a message; the
admin keeps its switch, words, layout and channels; the sending is [channels](channels.md)'.

## Declaring and sending

```php
Hata::outbox()->add(OrderForTeam::class);          // a provider's boot()
Hata::outbox()->send(OrderForTeam::class, $order); // where it happens
```

A message extends `OutgoingMessage`: `key()`, `audience()` (`Audience::Team` or `Customer`), `label()`, `group()`,
`placeholders()`, `values($record)`, `defaults($locale)`, `layouts()`, `sample()`; and, with defaults, `description()`,
`viewData()`, `recipient()`, `locale()`, `replyTo()`, `url()`, `payload()`, `event()`. The registry (`Outbox`) is on the
shared base ([admin-extensions](admin-extensions.md)) of `OutgoingEntry` (`key`, the class, `order`, `defaultLayout`,
`permission`), so `modify()` and `remove()` work.

**The record uses `HasDeliveries`** ([channels](channels.md), "What a delivery is about"): a delivery holds a customer's
address and goes with the record. It need not be `Deliverable`.

`send()` waits for the commit (nothing goes after a rollback) and never throws: what fails is a warning with the
message's class and the record's key.

| Audience | Rows | Starts |
|---|---|---|
| `Team` | one for each active ticked channel (or person), none without a channel | on |
| `Customer` | one of type `email`, no channel, the address as `target`; none without a valid address | off |

The deliveries are queued on `hata.outbox.queue` (null: the default queue).

**At every attempt** the switch, the words, the layout and the record are read anew, so "Send again" after a correction
sends the corrected letter; a customer's goes to the address the record has then. Final failures: the message is off
(`outgoing_off`), not registered any more (`outgoing_unknown`), the record has no address (`no_recipient`), and the
channel ones.

## Stored

`outgoing_messages` (`Hata\Models\OutgoingSetting`, morph name `outgoing_message`): `key`, `is_active`, `layout`, `texts`
(`{locale: {subject, intro, outro, short}}`), and `channel_outgoing_message`. No row until the admin saves;
`OutgoingSetting::for($key)` gives the code's defaults till then.

## The words

`subject`, `intro` and `outro` are the email's, `short` the text for every other channel, followed by the link to the
record. `{name}` is replaced once (`Words::fill()`), never compiled; `Words::unknown()` names what the message does not
have. An empty field takes the default of the language. Line breaks are taken out of a subject. A layout escapes what it
prints.

A `Team` message is in the site's default interface language. A `Customer` one is in the record's content language, or
the default content language.

## Email layouts

The package's (`layouts()`: name => view, the first is the fallback) and the site's files
`resources/views/hata/mail/<message, dots as hyphens>/<name>.blade.php` (`hata.outbox.layouts_path`), one of which
replaces the package's of the same name. Names are lowercase letters and digits joined by hyphens; `<name>-text` is the
plain version, not an option. A name is shown from the site's line `hata_mail.<message>.<name>`, else made of the file's.

A layout receives `$subject`, `$intro`, `$outro`, `$url` and the message's `viewData()`. Ready parts with inline styles:
`<x-hata::mail.frame :heading>` (with a `footer` slot), `.button :url`, `.panel`, `.rows :rows`.

Which one: the admin's, else the entry's `defaultLayout`, else the package's first. One that is gone or throws gives way
to the package's first, with a warning naming the message and the layout. Without a `-text` view the plain version is the
words and the link.

`Composer::compose($message, $setting, $record)` gives the `ChannelMessage`: the subject as its title, `short`, `letter`
(a rendered `Letter`, which `EmailChannel` sends as it is), `event` and `payload`.

## Tests

`tests/Feature/Outbox/`, with the two messages of `workbench/packages/reviews`.
