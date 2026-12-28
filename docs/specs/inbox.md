# Forms and messages

> Design: `docs/superpowers/specs/2026-12-22-forms-design.md` (v0.33.0), decision 125. The guide for a site:
> `website/src/content/docs/data/public-forms.md`.

A public form is an address that goes into the `action` of any HTML form, on this site or another. What is sent is
stored as a message under the form's next number. The admin and the documentation say "Forms" and "Messages"; the code is
`Hata\Inbox` and the tables `inbox_*`, since `Hata\Forms` is the admin's form core ([forms](forms.md)). The channels are
`Hata\Channels`, on their own ([channels](channels.md)): nothing in them knows a form.

## Data

One migration, `2026_12_22_000001_create_inbox_tables`. Models `Hata\Models\Inbox{Form,Message}`, in the
morph map as `inbox_form`, `inbox_message`.

- **`inbox_forms`**: `name`; `code`, the address, 8 random characters of base62, unique, made when the form is created
  and drawn again while taken; `key` (nullable, unique, `InboxForm::KEY_PATTERN`), the name code relies on; `is_active`;
  `redirect_url`; `own_site_only` (true); `allowed_domains` (JSON list, read only when that is off; empty: anywhere); `rate_limit` (5); `bot_check` (false); `notifies`; `last_number`.
  `code` and `last_number` are not fillable. A message does not touch the form's `updated_at`.
- **`inbox_messages`**: `form_id` (cascade), `number` (unique in the form), `data`, `status` (`MessageStatus`: `new`,
  `read`, `archived`, `spam`), `note`, `search_text`, `page_url` (the `Referer`, http or https only, cut to 2048), `locale` (the visitor's language, `VisitorLanguage`; null when
  the site has none that fits),
  `user_agent` (cut to 512), `ip` (masked), `created_at`, `read_at`; no `updated_at`. `data` is JSON in a **text**
  column, because MySQL's JSON type puts the keys in an order of its own and the order of the fields is shown.
  `search_text`, every value in lowercase, follows `data` when the model is saved (`HasSearchIndex` on that column).
  `subject_type`, `subject_id` (nullable, no foreign key): the record it is about, see "A message about a record".
  Indexes `(subject_type, subject_id)`, `(form_id, status,
  created_at)` and `(status, created_at)`, the second for lists and counts over every form.
- **`inbox_channel_form`**: `form_id`, `channel_id` (the primary key; both cascade): which forms use which channels
  (`InboxForm::channels()`, `ChannelConnection::forms()`). A message goes through the active ones
  (`InboxForm::activeChannels()`); its deliveries are rows of `channel_deliveries` ([channels](channels.md)).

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
| 7 | with `bot_check` on, and its keys in the site: the check for robots ([security](security.md)) | 422 `bot_check` |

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
- **The check for robots** is a switch of the form, off at first, since its HTML needs the widget: `@hataBotCheck('contact')` in a theme (nothing while the switch or the keys are off), the example's HTML elsewhere; another
  site's domain is added to the widget in Cloudflare. Its answer, `_bot_check`, is not stored. A refusal leaves no event: a visitor's full address is stored nowhere here.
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

## Deliveries

A message is told of through the form's channels, on the queue `hata.forms.queue`; attempts, retries and "Send again" are in
[channels](channels.md). `Messages::release(InboxMessage)` is "Not spam": `spam` becomes `new`, and the deliveries are made and sent unless the
message had some before.

## The admin

Two core resources ([resources](resources.md)) in a menu group of their own, `forms` ([admin-menu](admin-menu.md)): "Forms" and
"Messages". Both are ordinary resources, so a module extends them on `resources.forms` and
`resources.form-messages`, and `relations.forms.messages` and `relations.form-messages.deliveries`.

| Permission | Lets |
|---|---|
| `forms.view`, `create`, `edit`, `delete` | the forms; with `create` or `edit`, picking a form's channels by name and type, without seeing their settings or address |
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
- **A row:** who wrote (`InboxMessage::senderName()`, the field `name`, else the first field that was filled in), the contact (the first valid
  address, else phone), the form, the record it is about (from `xl`), the number, the time. A new one is bold with a dot. On a phone the contact stands under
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

### A message about a record

A form on a record's page may say which record it stands on, so its messages are read on that record in the admin.

- **In the theme:** `@hataFormRecord($record)` inside the `<form>` prints a hidden field `_record` with
  `type|key|signature` (`MessageSubject`): the morph type, the key and an HMAC with the application's key. It has no end, since a page may be cached;
  after `APP_KEY` changes, cached pages send messages without a record. Nothing is printed for null, a record not stored, or a key that is not a whole number.
- **On receiving** the signature is checked before the database is asked, then the record is found with its model's own scopes. A
  field that is wrong, or a record that is gone or in the trash, never costs the message: it is stored about nothing. The field is not one of the
  message's own (`Submission` drops names with `_`), and a caught bot's is not read. The signature says that this site printed the field for that record, not who sent it: a visitor
  may send it again from elsewhere.
- **On the record:** a resource or a content type lists `Hata\Resources\RelationManagers\RecordMessagesRelationManager` in
  `getRelations()`. The tab shows who wrote, the first four fields, the form, the language, the status and the time, with the messages' own tabs and
  actions; its badge counts the new and the read. The model needs nothing: the manager gives it the relation `formMessages`
  (`prepareModel()`, `MessagesAbout`), unless it has a method of that name. For who may view messages and view or edit the record.
- **Translations:** the messages about every translation of the record are shown on each of them, as they are linked now (a
  subquery by the group, nothing is stored of it); those in the trash count too.
- **On the message** and in the list of all messages the record is named by its resource's `getRecordTitle()`, a link for
  who may open it. When it is deleted the message stays and says "The record is deleted"; so does one of a model the site no longer has.

Nothing is published and nothing is counted from the answers: a review is a message until the site makes something of it.

### Forms

**A form's page has two tabs** (`hasCombinedRelationManagerTabsWithContent()`, `ContentTabPosition::After`): Messages
(`MessagesRelationManager`: the messages' own list, tabs and actions, of this form alone, opening on All; its badge counts the
new ones; for who may view messages) and Edit, the settings with one field a row. A new form opens on Edit, where its
address is.

`FormResource`, `/admin/forms`: the name, the address with a copy button, on or off, the new and all messages. A form's page
holds the address, the settings, an example of HTML to copy (with `_gotcha`), the switches and the channels it uses.

- `key` against `KEY_PATTERN` and unique; `redirect_url` is `http(s)://` or a page of this site (`/thanks`; `//host` and
  `javascript:` are refused); "Only from this site" (`own_site_only`) is on in a new form; off, it shows `allowed_domains`, which, one a line, are stored as hosts (`https://www.example.com/a` becomes
  `example.com`), 50 at most; `rate_limit` 1 to 65535; `bot_check`, with a hint that says when the site has no keys.
- Delete says how many messages go with the form. A form with messages is deleted only by who may delete messages. There is
  no bulk delete.
- **Channels**: a list of checkboxes, each with the channel's name and type ("switched off" beside one that is). Nothing of a
  channel's settings is read. With no channels in the site it says what they are for; a link opens their page for who may view it.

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

On a record's page `@hataFormRecord($record)` inside the form ties the message to it ("A message about a record").

## Config

`hata.forms`: `path` (`f`), `max_per_minute` (120), `queue` (the queue of the deliveries' jobs, null: the default one),
`prune` (false) and `retention_months` (12), these two set in Site settings. `hata.channels`: `classes` (the site's own
`Channel` classes) and `allow_private_webhooks` (false).

## Cost

Public pages: nothing, or one query on a page that calls `hata_form_url()`. A submission: five queries (the form, its
channels, the number counted up and read, the message) and one insert of the deliveries, plus the cache store's own when
the cache is in the database; a caught bot four. One cache delete for the badge. After the response: one query and the push of a job for each delivery,
when there are any, and for the bell one query and an insert for each user who may view messages. An attempt: four or five queries. `hata:deliver` with nothing due: one, by index.

A form that names its record costs one query more on receiving; the page that prints the field none. A record's tab costs its badge's count
on the edit page, and its list, only where the resource lists the manager.

In the admin, outside the section: one cache read, for a user who may view messages. The lists cost a fixed number of
queries: messages the page, its count, the tabs' counts (one query), the forms' names and the filter's, and one for each kind of record they are about; forms the page with its
two counts, and its count; channels the page with its count of forms, and its count. A form's Edit adds four small queries for
the channels to pick.

## Tests

`tests/Feature/Inbox/ReceiveTest.php` (storing, each refusal, domains and CORS, a caught bot, the redirect),
`MessageSubjectTest.php` (the signed record, what a wrong one does, the record's tab, translations, the names in the lists),
`ThanksPageTest.php` (languages, the theme's view), `FormAddressTest.php` (the helper, codes, hosts, the path),
`DeliveryTest.php` (the rows, after the response, retries, one send of two, the command, the job on a real queue, "Send
again", "Not spam", a test, the registry), `EmailChannelTest.php`, `WebhookChannelTest.php`, `MessengerChannelsTest.php` (Telegram, Slack, the text, the waits),
`tests/Feature/Admin/Inbox/{FormMessageResourceTest,FormResourceTest,FormsSettingsPageTest}.php` (permissions and forged
actions, tabs, search, queries, reading, links and escaping, deliveries, the bell, the badge; the form's rules and the
channels it picks; the channels and their secrets; the settings), `tests/Feature/Console/{PruneFormMessagesTest,MakeFormChannelTest}.php`,
`tests/Unit/Inbox/{MaskedIpTest,PublicHttpAddressTest}.php`. No test needs DNS or the network: `HostResolver` is replaced
in the container (`Tests\Fixtures\Inbox\FakeHostResolver`).
