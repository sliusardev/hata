# Message Templates Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** code declares a message, the admin edits its words, layout and channels, and it reaches the team or a customer with every delivery logged.

**Architecture:** channels and deliveries stop belonging to forms: a delivery points at any record. `Hata\Outbox` stands on top: a registry of messages, their stored settings, and a composer that turns a message and a record into a `ChannelMessage` with a letter in it. The admin is an ordinary resource over the stored settings.

**Tech Stack:** as Hata; no new dependency.

**Spec:** `docs/superpowers/specs/2026-12-24-message-templates-design.md`. Read `docs/specs/inbox.md` before Task 1.

## Global Constraints

- Branch `message-templates`; target v0.44.0. Merge, push and tag only on the owner's yes.
- The repository is public: nothing of a client in code, tests, docs or commit messages.
- A shipped migration is not edited; the new one works with rows in it on SQLite, MySQL and PostgreSQL.
- `Team` starts on, `Customer` starts off. A customer gets email only.
- Sending never throws into the caller and starts after the commit. No query on a public page.
- Words are plain text: placeholders are replaced, never compiled as Blade; HTML is escaped where it is shown.
- Error texts and logs hold nothing of the message, no token and no address.
- Lines in `en` and `uk` together. One field a row. Specs change in the same commit as the code.
- While working: the nearest test files only; full suites at the end.

## Review Focus

- A name with `{total}` or HTML typed by the buyer: placed as it is, not replaced a second time, escaped in the letter. (Task 2)
- A site's layout with a PHP error: the package's letter goes out, the log names the layout. (Task 2)
- The message is switched off, or removed from code, while a delivery waits for a retry: a final failure that says why. (Task 2)
- A record deleted with deliveries waiting: they go with it, the job does nothing. (Task 1)
- A role that had `form-channels.edit` still edits channels after the migration, also where `channels.edit` exists already. (Task 1)

## Files

| Path | Responsibility |
|---|---|
| `database/migrations/2026_12_24_000001_free_channels_from_forms.php` | tables and permissions renamed, deliveries of any record |
| `database/migrations/2026_12_24_000002_create_outgoing_messages_tables.php` | the stored settings and their channels |
| `src/Models/{ChannelConnection,ChannelDelivery}.php` | were `InboxChannel`, `InboxDelivery`; the factories too |
| `src/Channels/{Deliverer,Deliveries,Deliver}.php` | were in `src/Inbox`; `Deliver` was `DeliverMessage` |
| `src/Channels/{Deliverable,HasDeliveries}.php` | what a delivery may be about |
| `src/Channels/{Letter,LetterMail}.php` | a composed letter and its sending |
| `src/Outbox/{OutgoingMessage,OutgoingEntry,Outbox,Audience}.php` | declaring and sending |
| `src/Outbox/{Words,Layouts,Composer}.php` | placeholders and defaults; the files; message and record to `ChannelMessage` |
| `src/Models/OutgoingSetting.php` | a message's switch, layout, texts, channels |
| `resources/views/components/mail/{frame,button,panel,rows}.blade.php` | ready parts of a letter |
| `src/Resources/{ChannelResource,OutgoingMessageResource}.php` | the admin; the first was `FormChannelResource` |
| `src/Console/Commands/{Deliver,MakeMailLayout}.php` | `hata:deliver`, `hata:mail-layout` |
| `docs/specs/channels.md`, `docs/specs/outbox.md` | new specs; `inbox.md` keeps the forms |

---

### Task 1: channels and deliveries are everyone's

**Test:** `tests/Feature/Channels/{DeliverableTest,FreeChannelsMigrationTest}.php`; the existing Inbox tests, changed in names only.

**Interfaces (produces):**
- `Deliverable` (interface): `deliveries(): MorphMany`, `toChannelMessage(): ChannelMessage`. `HasDeliveries` (trait) gives `deliveries()` and deletes them when the model is deleted for good.
- `ChannelDelivery`: `subject(): MorphTo`, `outgoing` (`?string`), the rest as `InboxDelivery`.
- `Deliveries::rowsFor(iterable $channels): list<array>`; `storeWith(Closure $channels, Closure $store): mixed`; `store(Model $subject, array $rows, ?string $outgoing = null): void`; `dispatch(Model $subject): void`. `release()` moves to `Hata\Inbox\Messages`: it is about spam.
- `Deliverer::deliver()`, `again()`, `due()` as before; `test(ChannelConnection $channel, ?ChannelMessage $message = null): Receipt`.

**The migration:** `inbox_channels` renamed to `channel_connections`; `channel_deliveries` created new (`subject_type`, `subject_id`, index on both; `outgoing` nullable, 64; other columns and indexes as they were), filled from `inbox_deliveries` with the subject type `inbox_message`, the old table dropped. Permissions `form-channels.{view,create,edit,delete}` are renamed; where the new name exists, the roles and users of the old one are joined to it and the old one is deleted. spatie's cache is forgotten. `down()` puts the tables back.

- [x] **Step 1: failing tests**

```php
it('delivers a record that is not a form message', ...);               // Review with HasDeliveries: Http::fake, webhook gets it, row Sent, subject is the review
it('deletes the deliveries with their record, and the waiting job does nothing', ...);
it('keeps the deliveries of a soft-deleted record', ...);
it('deletes the deliveries of pruned form messages', ...);             // hata:forms-prune goes past model events
it('deletes the deliveries of a form deleted with its messages', ...); // the cascade goes past them too
it('moves channels and deliveries with their rows', ...);              // rows before → the same status, attempts, target after; subject_type 'inbox_message'
it('renames the permissions and keeps the roles', ...);                // with and without an existing channels.edit
```

- [x] **Step 2:** `vendor/bin/pest tests/Feature/Channels` → FAIL, class not found.
- [x] **Step 3: the migration, models and moved classes.** Morph map: `channel_connection`, `channel_delivery`, no `inbox_channel` or `inbox_delivery`. `InboxForm`'s deleting removes its messages' deliveries by a subquery before the cascade.
- [x] **Step 4: names.** Resource key and route `channels`, permissions `channels.*`, `hata:deliver` (every minute, `withoutOverlapping(5)`), the menu group `messaging` (order 160, uk «Сповіщення і канали», en "Messages and channels") with Channels in it (order 20). `DeliveriesRelationManager` takes any owner; the words about spam stay with form messages. `hata.forms.queue` stays the forms'; `hata.channels.queue` (null) is new for the rest.
- [x] **Step 5:** `grep -rnE "InboxChannel|InboxDelivery|form-channels|forms-deliver|inbox_deliver" src config resources tests stubs workbench docs/specs website/src` → only the new migration's own lines and history.
- [x] **Step 6:** `vendor/bin/pest tests/Feature/Channels tests/Feature/Inbox tests/Feature/Admin/Inbox tests/Feature/Admin/AdminMenuTest.php tests/Feature/Console tests/Feature/Database/RoleSeederTest.php tests/Feature/Support/Permissions tests/Feature/Resources/ResourceRegistryTest.php tests/Feature/Features` → PASS; the migration test on MySQL and PostgreSQL too; `vendor/bin/phpstan`, `vendor/bin/pint`.
- [x] **Step 7: specs** `channels.md` (cut out of `inbox.md`), `inbox.md`, `admin-menu.md`, `roles.md`, `package.md`; CLAUDE.md's links. Commit.

### Task 2: declaring, composing, sending

**Test:** `tests/Feature/Outbox/{WordsTest,LayoutsTest,SendTest,OutboxRegistryTest}.php`; two messages in `workbench/packages/reviews`: `reviews.new-team` and `reviews.thanks-customer`, over `Review`.

**Interfaces:**
- Consumes: Task 1.
- `OutgoingMessage` (abstract), the methods of the spec's table with these signatures: `static key(): string`, `static audience(): Audience`, `label(): string`, `description(): ?string`, `group(): string`, `placeholders(): array<string, string>`, `values(Model $record): array<string, string>`, `defaults(string $locale): array{subject: string, intro: string, outro: string, short: string}`, `layouts(): non-empty-array<string, string>`, `viewData(Model $record): array`, `sample(): Model`; with defaults: `recipient(Model): ?string` null, `locale(Model): ?string` null, `replyTo(Model): ?string` null, `url(Model): ?string` null, `payload(Model): array` [], `event(): string` the key.
- `OutgoingEntry` (`key`, `message` class, `order`, `defaultLayout`, `permission`); a site changes a layout in code with `Hata::outbox()->modify('reviews.new-team', fn (OutgoingEntry $entry) => $entry->with(defaultLayout: 'compact'))`.
- `Hata::outbox(): Outbox`; `add(string|OutgoingEntry)`, `message(string $key): ?OutgoingMessage`, `send(string $class, Model $record): void`.
- `OutgoingSetting`: `key`, `is_active`, `layout`, `texts` (`array<locale, array<string, string>>`), `channels(): BelongsToMany`; `static for(string $key): self`, unsaved with the code's defaults when there is no row.
- `Words::fill(string $text, array $values): string`, one pass (`strtr`), and `Words::unknown(string $text, array $placeholders): list<string>`, by `/\{([a-z][a-z0-9_]*)\}/`.
- `Layouts::options(OutgoingMessage $message): array<string, string>` (name => label), `view(OutgoingMessage $message, ?string $name): string`, `folder(string $key): string` (`resources/views/hata/mail/<key, dots as hyphens>`). Names match `/^[a-z0-9]+(-[a-z0-9]+)*$/`; a name ending in `-text` is the plain version, not an option.
- `Composer::compose(OutgoingMessage $message, OutgoingSetting $setting, Model $record): ChannelMessage`.
- `ChannelMessage` gets `?string $short = null` and `?Letter $letter = null`; `text()` with a short text is it and the link, cut as before. `Letter` (readonly): `subject`, `html`, `text`, `replyTo`, already rendered, so a broken layout is found while composing.

**Sending:** `send()` waits for `DB::afterCommit`, catches everything and logs the class and the key. Off: nothing. `Team`: a row per active ticked channel. `Customer`: one row of type `email`, `channel_id` null, `target` the address, only for a valid address (`Contacts::isEmail`). `Deliverer` sees `outgoing`, reads the setting and composes at the attempt; a customer's goes to `recipient()` as it is now, in `locale()` or the default content language. Final failures with lines of their own: `outgoing_off`, `outgoing_unknown`, `no_recipient`.

- [ ] **Step 1: failing tests**

```php
it('replaces placeholders once, whatever the values hold', ...);       // name = '{total} <b>x</b>' → stays '{total} <b>x</b>' in text, escaped in HTML
it('takes line breaks out of a subject', ...);                         // "A\r\nBcc: x" → "A Bcc: x"
it('uses the default words of the language where a field is empty', ...);
it('sends a team message to each ticked channel, the letter by mail and the short text elsewhere', ...);
it('gives a channel type Hata does not know the short text', ...);     // a fake channel's send() sees text() = short + link
it('sends nothing to a customer until it is switched on', ...);        // no row; on → Mail::assertSent to the record's address in its language
it('sends nothing to a customer without a valid address', ...);
it('waits for the commit, and nothing goes after a rollback', ...);
it('does not fail the caller', ...);                                   // values() throws; the channels table is gone
it('sends the corrected record again', ...);                           // change the record after a failure, again() → the new value
it('ends a waiting delivery whose message is off or gone', ...);       // Failed, next_attempt_at null, its reason
it('offers the site\'s layouts beside the package\'s, the same name replacing', ...);
it('falls back to the package\'s first layout when one is missing or throws', ...); // sent, one warning naming key and layout, no message text
it('takes the default layout from code until the admin picks one', ...);
it('is on for a team message and off for a customer\'s, whatever the class says', ...);
```

- [ ] **Step 2:** `vendor/bin/pest tests/Feature/Outbox` → FAIL.
- [ ] **Step 3: tables, model, registry, `Words`, `Layouts`.**
- [ ] **Step 4: `Letter`, `Composer`, `EmailChannel`, `Deliverer`, `Outbox::send()`.**
- [ ] **Step 5: the ready parts** `<x-hata::mail.frame>` (brand, heading, slot, footer; 600 px, one column under 620 px), `.button`, `.panel`, `.rows`; inline styles, tables, light only. The two test layouts are made of them.
- [ ] **Step 6:** `vendor/bin/pest tests/Feature/Outbox tests/Feature/Channels tests/Feature/Inbox` → PASS; phpstan, pint.
- [ ] **Step 7:** spec `outbox.md`; commit.

### Task 3: the admin and the command

**Test:** `tests/Feature/Admin/OutgoingMessageResourceTest.php`, `tests/Feature/Console/MakeMailLayoutTest.php`.

**Interfaces:** `OutgoingMessageResource`, key `outgoing-messages`, menu "Templates" (group `messaging`, order 10), permissions `outgoing-messages.{view,edit}`; no create, delete, bulk or replicate. Opening the list or a message adds the missing rows of the registered messages (`OutgoingSetting::sync()`, one read, an insert only when something is missing); rows of messages no longer in code are not listed and stay.

- [ ] **Step 1: failing tests**

```php
it('lists the registered messages with whom they are for and where they go', ...);
it('says that nobody gets a team message with no active channel', ...);
it('refuses a placeholder the message does not have, naming it', ...); // '{totall}' → error on that field, nothing stored
it('stores the words per language for a customer\'s message, one set for the team\'s', ...);
it('refuses a layout and a channel that are not offered', ...);        // forged state
it('shows channels by name and type only', ...);                       // no target, no settings in the HTML or the state
it('previews what is typed, not what is stored, in a sandboxed frame', ...); // <iframe sandbox="" srcdoc>
it('tests through the ticked channels, a customer\'s to who asks, and stores nothing', ...);
it('puts the default words back', ...);
it('lets who may only view change and test nothing', ...);
it('writes a site\'s layout from a ready one and never over a file', ...); // hata:mail-layout reviews.new-team compact --from=full
```

- [ ] **Step 2:** run both files → FAIL.
- [ ] **Step 3: the resource.** Sections as in the spec's sketch, one field a row; a `Customer` message has no Channels and Messengers, and a tab per content language. Preview (a modal, phone and computer width), "Send a test" and "Default words" are form actions with `outgoing-messages.edit`; preview needs `view`. Placeholders are buttons that insert at the cursor of the last field.
- [ ] **Step 4: `hata:mail-layout {message} {name} {--from=}`.** Copies the view and its `-text` file; unknown message, bad name or an existing file: an error, exit 1.
- [ ] **Step 5:** `vendor/bin/pest tests/Feature/Admin/OutgoingMessageResourceTest.php tests/Feature/Console/MakeMailLayoutTest.php` → PASS; `npm run build` when CSS or JS changed, then republish in the demo.
- [ ] **Step 6: browser pass in the demo**: list, both kinds of message, preview, test, at 390 and 1280 px, light and dark, by keyboard. The demo's migrations need the owner's word.
- [ ] **Step 7:** specs `outbox.md`, `admin-menu.md`, `roles.md`; commit. **The owner looks here.**

### Task 4: the guide and the release

- [ ] **Step 1:** a guide `website/src/content/docs/data/message-templates.md` (declare a message, a layout of one's own, a new channel gets it by itself); `public-forms.md` and the channel guide with the new names; decision 139 and its line in CLAUDE.md: messages are declared in code, their words are the admin's, layouts are files of the package and the site; channels belong to no module.
- [ ] **Step 2:** one final review of the whole branch by a fresh reviewer; fix what it finds, each with a test.
- [ ] **Step 3:** `composer test`; MySQL and PostgreSQL in parts beside it; the browser suite; `npm run build` leaves `dist/` unchanged. All green.
- [ ] **Step 4:** release notes with the renamed things (permissions, command, classes, tables), the roadmap's line. Ask the owner: merge, push, tag v0.44.0.

Then the plan of the shop's step 4: its two messages with the full team letter, orders in the admin, settings, widgets.
