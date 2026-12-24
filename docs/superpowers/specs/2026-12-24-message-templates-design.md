# Message templates: what the site writes to its team and its customers

Date: 2026-12-24. Target: v0.44.0. Status: **approved by the owner on 2026-12-24**. Roadmap item 11. The approach is the owner's
choice; "Call" marks the author's decision, open to correction.

## Intent

Something happens on a site (an order is placed) and people must hear of it: first of all the team, in the channels it reads,
and, when the site wants it, the customer by email. Today only public forms can use the channels, and the words of a message are in
the code.

**Goals**
- Code declares a message; the admin switches it on or off, picks its channels and edits its words.
- The team gets a full letter by email and a short text in Telegram, Slack and any channel added later.
- Email layouts are files. A package brings ready ones, so letters work right after it is installed; the site adds its own or
  overrides the package's in a folder of its own, and the admin picks one.
- Every delivery is logged, retried and can be sent again, whoever made it.
- A failed message never costs what it is about: the order is stored first.

**Non-goals:** SMS and Viber; writing to customers in anything but email; editing a letter's HTML in the admin; messages created
in the admin (nothing would send them); newsletters; files attached; replacing the public forms' own message.

**Anti-goals:** a second delivery log or a second set of channels beside the forms'; a template that runs code typed in the
admin; a customer written to without the owner having switched it on.

## Approaches

1. **The frame in code, the words in the admin: chosen by the owner (2026-12-24).** Tables, buttons and data are Blade, in git; the
   subject, the opening and closing words and the short text are the admin's. A layout cannot be broken by an edit; moving its parts
   takes code.
2. The whole letter as HTML in the admin. Full freedom; one mistake breaks the letter in Gmail or Outlook, and changes go past git.
3. Everything in code, only switches in the admin. The simplest; every changed word is a deploy.

The owner added to the first: ready email layouts, switched between in the admin. They come with the package (the shop has its own
from the start); a site only adds to them, overrides them or makes new ones, in a folder of the site and **not of the theme**, so a change of
theme does not touch the letters.

## Declaring a message

```php
Hata::outbox()->add(OrderForTeam::class);        // a provider's boot()
Hata::outbox()->send(OrderForTeam::class, $order); // after the commit
```

`Hata\Outbox\OutgoingMessage`, an abstract class beside `Hata\Inbox`:

| Method | Says |
|---|---|
| `key()` | `shop.order-team`: stored, and the name of its folder of layouts with the dot as a hyphen |
| `label()`, `description()`, `group()` | how the list shows it |
| `audience()` | `Team` (through the ticked channels) or `Customer` (email only) |
| `placeholders()` | name => description: `number`, `total`, `name`, `phone` |
| `values($record)` | the placeholders' values, plain text |
| `defaults($locale)` | the first words: `subject`, `intro`, `outro`, `short` |
| `layouts()` | the package's email layouts, name => view; the first is the fallback |
| `viewData($record)` | what a layout receives beside the words |
| `recipient($record)`, `locale($record)` | the customer's address (null: nothing is sent) and language |
| `replyTo($record)`, `url($record)` | the letter's Reply-To; the record in the admin |
| `payload($record)` | the same for programs, for a webhook |
| `sample()` | an invented record for the preview and the test, never a real customer's |

The registry stands on Hata's shared base, so `modify()` and `remove()` work. `Team` starts switched on, `Customer` **starts
switched off** (the owner's decision); a message may not start a `Customer` one on.

## The words

- `subject`, `intro` and `outro` belong to the email; `short` is the whole text for every other channel, whatever its type. A
  channel added later needs nothing new.
- `{number}` is replaced by its value: a plain replacement, not Blade. Saving refuses a placeholder the message does not have, by
  name. Values are escaped where they are shown; line breaks are taken out of a subject.
- Plain text with line breaks (Call: a rich editor adds little to two short paragraphs).
- **Languages:** a `Team` message has one set of words, in the site's language. A `Customer` one has a tab per content language and
  goes in the language of the record; an empty field takes the default words of that language.
- "Default words" puts back what the code says.

## Email layouts

A layout is a Blade file. The admin's select offers, for each message, two sources as one list:

1. **the package's**, there from the installation: `layouts()`, files in the package
   (`hata-shop/resources/views/mail/shop-order-team/full.blade.php`);
2. **the site's**: `resources/views/hata/mail/<message>/<name>.blade.php`, e.g. `hata/mail/shop-order-team/compact.blade.php`.

| The site wants | It does |
|---|---|
| the ready letter | nothing |
| to change a ready one | a file with the same name: it replaces the package's, and an update of the package does not touch it |
| one more | a file with a new name: it is in the select at once |

- `php artisan hata:mail-layout shop.order-team compact` writes such a file as a copy of a ready layout (`--from=full`; the first one when not
  said), so nobody starts from an empty page. It never overwrites a file.
- The list is read from the folder, as the home page's templates are. A name is shown from the site's line
  `hata_mail.<message>.<name>` when there is one, else made of the file's.
- **From code:** `defaultLayout()` of the message says which one is used until the admin picks another, so a site may settle it in
  code by `modify()`.
- **A layout must never cost the message.** One that is gone (a deleted or renamed file) or throws gives way to the package's
  first layout, with a warning in the log and in the admin.
- Each layout receives `$subject`, `$intro`, `$outro`, `$url` and the message's `viewData()`. `<x-hata::mail.frame>`, `.button`,
  `.panel` and `.rows` are ready parts with inline styles, so a new layout is short.
- Every letter has a plain-text version: `<name>-text.blade.php` when there is one, else the package's.

## Channels and deliveries become everyone's

What is there now belongs to forms by name only: `Hata\Channels` knows no form. So the rest is freed too, in a new migration:

- `inbox_channels` becomes `channel_connections`, model `ChannelConnection`; `inbox_deliveries` becomes `channel_deliveries`, model
  `ChannelDelivery`, with `subject_type` and `subject_id` instead of `message_id`, and `outgoing` (the message's key, null for a form's).
- The database no longer deletes a subject's deliveries by itself: the trait `HasDeliveries` does when the model is deleted, and the
  pruning of form messages does it in its own batches.
- `Deliverer` and `Deliveries` move to `Hata\Channels` and keep their rules: the claim, the retries, "Send again". They ask the subject for its `ChannelMessage`.
- Permissions `form-channels.*` become `channels.*`; the migration renames them, so roles keep what they had.
- `hata:forms-deliver` becomes `hata:deliver`.
- `ChannelMessage` gains an optional short text and an optional letter. `EmailChannel` sends the letter when there is one; other
  channels send the short text with the link to the admin; a webhook gets `event` and `payload`.
- A customer's letter has a delivery row too, of type `email` without a channel. Its `target` is the address, and it is deleted with the
  record.

Words, layout and record are read when an attempt is made, so "Send again" after a correction sends the corrected letter.

## Data

`outgoing_messages`: `key` (unique), `is_active`, `layout` (nullable), `texts` (JSON by language), timestamps; and
`channel_outgoing_message` for the ticked channels. A row exists once the admin saves; until then the code's defaults
count. A `Team` message with no channel ticked goes nowhere.

## The admin

A menu group "Messages and channels" (Call; uk «Сповіщення і канали») with two items: "Templates" and "Channels", which moves here from "Forms".

**The list:** name, for whom, where it goes (the channels' names), on or off. A `Team` message that is on without a channel says
"Nobody gets it" with a link to Channels.

**A message**, one field a row:

```
New order, for the team                              [on]
Channels    [x] Managers' mail   [x] Telegram   [ ] Slack
Email       Layout   [ Full ▾ ]
            Subject  Order №{number}, {name}, {total}
            Opening  …
            Closing  …
Messengers  Text     Order №{number}, {total}. {name}, {phone}
            Placeholders: {number} {total} {name} {phone}   (a click inserts)
[Preview]   [Send a test]   [Default words]
```

- **Preview** shows the letter in a sandboxed frame, in phone and computer width, and the short text, from what is typed and not yet saved.
- **Send a test** goes through the ticked channels; a customer's goes to the address of who presses it. Nothing is stored.
- Permissions `outgoing-messages.view` and `.edit`; `admin` has them, `editor` does not. There is no create or delete.

## What the shop declares

In `hata-shop`, planned there after this release:

| Message | For | Starts |
|---|---|---|
| `shop.order-team` | the team: email and messengers | on |
| `shop.order-customer` | the buyer, by email, when they left one | **off** |

- The team's letter: number, date, source, language; a summary of total, positions and delivery; "Call", "Write" and "Open in the admin"; buyer, delivery,
  comment; the table of goods with a phone layout. Reply-To is the buyer. The IP is not in it.
- The short text: number, total, name, phone and the link to the order.
- An order the buyer corrected while it was `new` goes to the team again, its subject starting with "Corrected".
- The bell tells of a new order whatever the channels are.
- Letters about a confirmed or a sent order are not made now; each is one more class later.

## Cost

Nothing on a public page. Sending: the message's row, its channels and one insert, after the response; the rest is the queue's. No theme is
put in use for a letter.

## Tests

A customer's letter is not sent until switched on, and not without an address; an unknown placeholder is refused; a value with HTML is
escaped; a broken or missing layout falls back; a site's layout is offered, and replaces the package's by name; a type of channel
unknown to Hata gets the short text; two attempts at once send once; the subject's deliveries go with it; the forms' tests stay as they were,
but for names. The migration with rows in it on SQLite, MySQL and PostgreSQL.

## Order of work

1. Channels and deliveries freed from forms: migration, renames, permissions, specs.
2. `Hata\Outbox`: declaring, words, layouts, sending; a test message in `workbench/packages/reviews`.
3. The admin and `hata:mail-layout`: list, form, preview, test; a browser pass.
4. The guide in `website/`, final review, three databases, release.

Then the shop: its two messages, orders in the admin, settings.

## Left to the builder

Class layout beside the names above, index choice, the look of the ready parts, the wording of language lines (en, uk).

## Changes

- **2026-12-24, while planning** (`docs/superpowers/plans/2026-12-24-message-templates.md`): a message's row is made when the admin opens the list, not
  when it is first saved, so the admin is an ordinary resource; until then the code's defaults count as before. `defaultLayout` is
  on the registry's entry, where `modify()` reaches it. "Customer starts off" is the core's rule, not a method.
- **2026-12-24, Task 1:** the table is `channel_connections`, since a host may well have a `channels` of its own. Deliveries get new ids when they are
  moved (nothing refers to them), so PostgreSQL's sequence stays right. A delivery whose record went past its model is dropped at its next attempt.
- **2026-12-24, Task 2:** a site's layouts folder is `hata.outbox.layouts_path` (null: `resources/views/hata/mail`), and the queue
  `hata.outbox.queue`. A `Team` message's words are kept under the site's language. A record need only use `HasDeliveries`. A package
  layout without a `-text` view gets the words and the link as its plain version.
- **2026-12-24, Task 3:** a customer's words are folded sections per language, not tabs (tabs cannot be hidden for a team's
  message); a team's words are kept under `team`; the menu item shows only while a message is declared; the messengers'
  link says "Open". Preview, test and "Default words" are header actions, so that who may only view can preview.
- **2026-12-24, final review:** the preview says when a layout gave way to the package's (layouts are drawn by a copy of the view
  factory); a channel's templates are counted before it is deleted; a record's deliveries show when its resource lists
  `DeliveriesRelationManager`; the list is ordered by group and order, and a message's `permission` hides it.
