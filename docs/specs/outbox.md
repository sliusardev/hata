# Outgoing messages

> Since v0.44.0. Design: `docs/superpowers/specs/2026-12-24-message-templates-design.md`.

What the site writes to its team and its customers when something happens (`Hata\Outbox`). Code declares a message; the
admin keeps its switch, words, layout and channels; the sending is [channels](channels.md)'.

## Declaring and sending

```php
Hata::outbox()->add(OrderForTeam::class);          // a provider's boot()
Hata::outbox()->send(OrderForTeam::class, $order); // where it happens
```

A message extends `OutgoingMessage`: `key()`, `audience()` (`Audience::Team` or `Customer`), `label()`, `group()`,
`placeholders()`, `values($record)`, `defaults($locale)`, `layouts()`, `sample()`; and, with defaults, `description()`,
`startsActive()`, `viewData()`, `notice()`, `recipient()`, `locale()`, `replyTo()`, `url()`, `payload()`, `event()`. The registry (`Outbox`) is on the
shared base ([admin-extensions](admin-extensions.md)) of `OutgoingEntry` (`key`, the class, `order`, `defaultLayout`,
`permission`), so `modify()` and `remove()` work. The admin lists the messages by `group()`, then `order`; one with a
`permission` is listed and opened only for who has it.

**The record uses `HasDeliveries`** ([channels](channels.md), "What a delivery is about"): a delivery holds a customer's
address and goes with the record. It need not be `Deliverable`.

`send()` waits for the commit (nothing goes after a rollback) and never throws: what fails is a warning with the
message's class and the record's key.

| Audience | Rows | Starts |
|---|---|---|
| `Team` | one for each active ticked channel (or person), none without a channel | on |
| `Customer` | one of type `email`, no channel, the address as `target`; none without a valid address | off, unless `startsActive()` says on |

The deliveries are queued on `hata.outbox.queue` (null: the default queue).

**At every attempt** the switch, the words, the layout and the record are read anew, so "Send again" after a correction
sends the corrected letter; a customer's goes to the address the record has then. Final failures: the message is off
(`outgoing_off`), not registered any more (`outgoing_unknown`), the record has no address (`no_recipient`), and the
channel ones.

## Stored

`outgoing_messages` (`Hata\Models\OutgoingSetting`, morph name `outgoing_message`): `key`, `is_active`, `layout`, `texts`
(`{team|locale: {subject, intro, outro, short}}`), and `channel_outgoing_message`. No row until the admin saves;
`OutgoingSetting::for($key)` gives the code's defaults till then.

## The words

In `short` `*bold*` and `` `copied by a tap` `` are marks (`Channels\MessengerMarks`), read in the words and never in a
value: Telegram shows them, the others get plain text. A line of it whose placeholders are all empty is left out.
`subject`, `intro` and `outro` are the email's, `short` the text for every other channel, followed by the link to the
record ("Open: …"). `{name}` is replaced once (`Words::fill()`), never compiled; `Words::unknown()` names what the message does not
have, a mistyped `{Name}` or `{ total }` too. An empty field takes the default of the language. Line breaks are taken out of a subject. A layout escapes what it
prints.

A `Team` message is in the site's default interface language, its words kept under `team`, so they stay when that
language changes. A `Customer` one is in the record's content language, or
the default content language.

## Where they went

A delivery shows under its record when the record's resource lists it: `getRelations()` returns
`[DeliveriesRelationManager::class]` (`Hata\Resources\RelationManagers`), with "Send again" for who may edit the record, or, when the resource names a permission
(`sendAgainPermission()`), for who has it and may view the record, so a read-only resource offers it too. A
customer's row says "The customer". A resource that does not list it shows nothing: the failure stays on the row.

## A notice

`notice($record)` returns words put before the subject and before the messengers' short text ("Corrected:"), in the
letter's language. The admin's words cannot lose it, since it is not among them.

## Email layouts

The package's (`layouts()`: name => view, the first is the fallback) and the site's files
`resources/views/hata/mail/<message, dots as hyphens>/<name>.blade.php` (`hata.outbox.layouts_path`), one of which
replaces the package's of the same name. Names are lowercase letters and digits joined by hyphens; `<name>-text` is the
plain version, not an option. A name is shown from the site's line `hata_mail.<message>.<name>`, else as the message
calls it (`layoutLabels()`: name => words), else made of the file's.

A layout receives `$subject`, `$intro`, `$outro`, `$url` and the message's `viewData()`. Ready parts with inline styles:
`<x-hata::mail.frame :heading>` (with a `footer` slot), `.button :url`, `.panel`, `.rows :rows`.

Which one: the admin's, else the entry's `defaultLayout`, else the package's first. One that is gone or throws gives way
to the package's first, with a warning naming the message and the layout; the preview says so too. Layouts are drawn by a
copy of the view factory, so one that throws does not empty the page around it. Without a `-text` view the plain version is the
words and the link.

`Composer::compose($message, $setting, $record)` gives the `ChannelMessage`: the subject as its title, `short`, `letter`
(a rendered `Letter`, which `EmailChannel` sends as it is), `event` and `payload`.

## The admin

`OutgoingMessageResource`, `/admin/outgoing-messages` ("Templates"), permissions `outgoing-messages.view` and `.edit`; no
create or delete, for a super-admin too. Opening the list or a message adds the missing rows (`OutgoingSetting::sync()`);
rows of messages no longer in code are not listed and stay. The menu item shows while a message is declared.

- **The list:** name, for whom, where to (the active channels' names, "Nobody gets it", or "Email to the customer"), on.
- **A message:** channels (a team's), layout, placeholders (a click inserts at the cursor), subject, opening, closing, the
  messengers' text; a customer's has the words in a folded section per content language instead. A field shows the
  default words, and one left as they are stores nothing. Saving refuses an unknown placeholder, a layout or a channel that
  is not offered. The sections are declared for every language of the catalogue and show the site's (the form is built
  before the site's languages may be read).
- **Preview** (`view`): the letter as typed, in a frame that runs nothing (`sandbox=""`), computer or phone width, a
  language at a time, and the messengers' text.
- **Send a test** (`edit`): the invented record as typed, through the ticked active channels; a customer's to the address of
  who presses it. Nothing is stored.
- **Default words** (`edit`, in "⋮"): puts the code's words into the fields; Save keeps them.

`php artisan hata:mail-layout <message> <name> [--from=<layout>]` writes a site's layout (and its `-text`) as a copy of a
package's, and never over a file.

## Tests


`tests/Feature/Outbox/`, `tests/Feature/Admin/OutgoingMessageResourceTest.php`, `tests/Feature/Console/MakeMailLayoutTest.php`, with the two messages of `workbench/packages/reviews`.
