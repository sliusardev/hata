# Forms and messages

> Design and plan: `docs/superpowers/specs/2026-12-22-forms-design.md` (v0.33.0). In progress: this spec describes what
> is built, the address that receives and stores.

A public form is an address that goes into the `action` of any HTML form, on this site or another. What is sent is
stored as a message under the form's next number. The admin and the documentation say "Forms" and "Messages"; the code is
`Hata\Inbox` and the tables `inbox_*`, since `Hata\Forms` is the admin's form core ([forms](forms.md)).

## Data

One migration, `2026_12_22_000001_create_inbox_tables`. Models `Hata\Models\Inbox{Form,Message,Channel,Delivery}`, in the
morph map as `inbox_form`, `inbox_message`, `inbox_channel`, `inbox_delivery`.

- **`inbox_forms`**: `name`; `code`, the address, 8 random characters of base62, unique, made when the form is created
  and drawn again while taken; `key` (nullable, unique, `InboxForm::KEY_PATTERN`), the name code relies on; `is_active`;
  `redirect_url`; `allowed_domains` (JSON list, empty: anywhere); `rate_limit` (5); `notifies`; `last_number`.
  `code` and `last_number` are not fillable. A message does not touch the form's `updated_at`.
- **`inbox_messages`**: `form_id` (cascade), `number` (unique in the form), `data`, `status` (`MessageStatus`: `new`,
  `read`, `archived`, `spam`), `note`, `search_text`, `page_url` (the `Referer`, http or https only, cut to 2048),
  `user_agent` (cut to 512), `ip` (masked), `created_at`, `read_at`; no `updated_at`. `data` is JSON in a **text**
  column, because MySQL's JSON type puts the keys in an order of its own and the order of the fields is shown.
  `search_text`, every value in lowercase, follows `data` when the model is saved. Indexes `(form_id, status,
  created_at)` and `(status, created_at)`, the second for lists and counts over every form.
- **`inbox_channels`**: `form_id` (cascade), `type`, `is_active`, `settings` (encrypted JSON, hidden from arrays).
- **`inbox_deliveries`**: `message_id` (cascade), `channel_id` (null when the channel is deleted), `type`, `target`,
  `status` (`DeliveryStatus`: `pending`, `sent`, `failed`), `attempts`, `next_attempt_at`, `response_code`, `error`,
  `sent_at`. Nothing writes the last two tables yet.

Text is stored as it was typed and **escaped where it is shown**, never before storing.

## The address

`/<path>/{code}`, `path` from `hata.forms.path` (`f`): one segment of lowercase letters, digits and hyphens that is no
content language's code or prefix, else the routes fail to register (`FormsPath`). `ReservedSlugs` takes the segment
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
| 1 | the form exists; it is on | 404 `not_found`; 410 `inactive` |
| 2 | with `allowed_domains`: the host of `Origin`, else (none, or `null`) of `Referer`, is one of them; `www.`, the port and the letter case do not count, an international name matches its ASCII form; the site's own host always passes | 403 `domain` |
| 3 | the body (`Submission::fromRequest()`): 50 fields, 10 KB a value, 64 KB of names and values in all, two levels below a field (`a[b][c]`); a JSON body is an object | 413 `too_large`; 422 `invalid` |
| 4 | `rate_limit` messages of a visitor in ten minutes, then `hata.forms.max_per_minute` (120) of the form from everyone | 429 `rate_limited` |
| 5 | `_gotcha` filled in: not a refusal, see below | |
| 6 | something besides spaces is filled in | 422 `empty` |

- Only the body is read: the query string and files are ignored. Fields whose name starts with `_` are Hata's and are not
  stored or counted. A group of checkboxes (`days[]`) is one field.
- Text that is not valid UTF-8 is read as windows-1251. A script's number, boolean or null is stored as the text a
  browser's form would send (`5`, `true`, an empty string).
- The visitor's IP is in the rate limiter's cache key as a keyed hash, and in the message masked (`MaskedIp`: IPv4 /24,
  IPv6 /48); in full it is stored nowhere.
- Storing is one transaction: `last_number` is counted up with an `UPDATE`, which locks the form's row to the end, and
  read back, so two submissions at once never get one number.
- **A caught bot** (`_gotcha`): the message is stored as `spam` and answered exactly as a real one, headers and
  number included. `handle()` returns it like any other; the caller must not tell them apart in the answer.

**The answer.** A script (it accepts or sends JSON, or `Sec-Fetch-Mode` is not `navigate`) gets `{"ok": true, "number": 312}`
or `{"ok": false, "error": "rate_limited"}` with the status. A person gets a 303 to the form's `redirect_url`, else to
the thank-you page; a refusal is a page of its own (`hata::site.form-refused`) with the same status. A redirect address in
the request is ignored: it would make the site an open redirect.

**CORS.** An `Origin` that may send to the form is echoed in `Access-Control-Allow-Origin`, with a refusal too, so a script
can read why; any other gets no header. `Vary: Origin` always; no credentials.

## The thank-you page

`theme::forms.thanks` (gets `$form`), else `hata::site.form-thanks` (`ThemeViews::formThanks()`, [themes](themes.md)).
`noindex` in the head and as `X-Robots-Tag`. The address has no language, so the page speaks that of the page the form is on:
the prefix of the `Referer` when it is this site (no prefix: the default language), else the first language of
`Accept-Language` that is on, else the default. The refusal page does the same.

## In a theme

`hata_form_url('contact')` (`src/Inbox/helpers.php`) gives the address by the form's `key`: the code differs between
databases, the key does not. An unknown key gives an empty string and one warning in the log per request. The keys are read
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

`hata.forms`: `path` (`f`), `max_per_minute` (120); `queue`, `allow_private_webhooks`, `prune` and `retention_months` are
declared for the deliveries and the pruning and read by nothing yet.

## Cost

Public pages: nothing, or one query on a page that calls `hata_form_url()`. A submission: four queries (the form, the
number counted up and read, the message), plus the cache store's own when the cache is in the database.

## Tests

`tests/Feature/Inbox/ReceiveTest.php` (storing, each refusal, domains and CORS, a caught bot, the redirect),
`ThanksPageTest.php` (languages, the theme's view), `FormAddressTest.php` (the helper, codes, hosts, the path),
`tests/Unit/Inbox/MaskedIpTest.php`.
