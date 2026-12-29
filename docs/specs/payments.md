# Online payments

> Decision 144. Design with its changes: `docs/superpowers/specs/2026-12-29-payments-design.md`. The guide for a site:
> `website/src/content/docs/data/payments.md`.

Any record of a site, or a payment made by hand in the admin, is paid for online (`Hata\Payments`). A payment service is one class;
nothing outside it names a service. Hata has monobank, WayForPay, LiqPay, Stripe, PayPal and Paddle, and outside production a test service that takes no money.

## Data

Migration `2026_12_29_000001_create_payment_tables`; morph names `payment_gateway` and `payment`. Sums are integers in minor units
(`Currency`: decimals by ISO 4217, `format()`, `toMinor()`, `toMajor()`, `codes()`, `names()`).

- **`payment_gateways`** (`PaymentGateway`): a connection to a service: `key` (ULID, in the address of its notices), `name`, `type`, `is_active`,
  `test_mode`, `settings` (encrypted, hidden; `HasSecretSettings`, shared with channels). One with payments cannot be deleted.
- **`payments`** (`Payment`): what is owed: `token` (its page), `subject` (a morph pair, none for one made by hand), `locale`, `gateway_id`, `mode`
  (`charge`, `hold`), `state` (`pending`, `held`, `paid`, `released`, `cancelled`), `amount`, `currency`, `captured_amount`, `refunded_amount`, `description`, `test`,
  `flag` (`late`, `mismatch`, `twice`, `unasked`: a person must look), `operation*` (what the service was asked and has not confirmed), `held_until`, `warned_at`, `paid_at`,
  `checked_at`. Gateway, mode and currency never change.
- **`payment_attempts`** (`PaymentAttempt`): each try at the service: our `reference`, its `external_id`, its own sums and state (also `failed`, `expired`),
  `data` and `next_step` (encrypted).
- **`payment_events`** (`PaymentEvent`): the history: what, how much, who, the service's code. No card, key or contact of the buyer is stored
  anywhere. A payment outlives its record.

## `Cashier`

The only writer of these tables, from the container; it checks no permission. A refusal is a `PaymentFailed`, whose `text()` may be shown.

| Method | What |
|---|---|
| `request($record, $gateway, $mode)` | the payment of a `Payable` record for its sum less what is paid or held (through any gateway): the open one again, else a new one; with nothing left, the one that has the money. May be called in a transaction |
| `create($gateway, $amount, $currency, $description, $mode, $locale, $user)` | one made by hand |
| `start($payment)` | where the buyer goes: `Redirect`, `FormPost` or `ProviderView`; a live attempt again while its step is reusable, else a new one |
| `apply($gateway, $notice)` | records a proven notice |
| `refresh($payment, $user)`, `complete($payment, $request)` | asks the service; the buyer came back |
| `capture()`, `release()`, `refund()`, `cancel()` | moves held or taken money; closes an unpaid one |

What it keeps:

- The payment's row is locked while it changes, and a service is never called inside a transaction (a `LogicException`).
- States go forward only, but a verified success is always recorded, also after a cancellation (`late`) or a first success (`twice`).
- Sum and currency are compared with the attempt's and with what is owed: other money is recorded and flagged `mismatch`, not "paid".
- Money that is kept, held or in question is never asked for again: `request()` locks all the payments of the record and takes it off. Money that came in another
  currency has no sum here, so that payment is given back until it is settled or cancelled.
- A refund nobody asked for here (the service's cabinet, a chargeback) is recorded and flagged `unasked`, unless the money was already flagged.
- `complete()` takes money only while the payment is open, its record is there, the feature is on and the attempt's sum is what is owed; else it only asks. A
  provider's `complete()` must be idempotent: it is called again when no answer came.
- `refresh()` asks about every attempt with money and the latest five others.
- A capture, release or refund is written down before the service is asked. While it is unconfirmed no other is begun; "nothing was done" is believed ten
  minutes after the call, and never while the service says that it works on it.
- The event `Hata\Events\PaymentChanged($payment, $from)` comes once a change, after the commit, and **at most once**: a process that dies in between, or
  a listener that throws, loses it. A listener should be queued, and a module reconciles from the record's money. Of a refund `$from` equals the state.

## A record that is paid for

The model implements `Payable` and uses `HasPayments` (`payments()`, `paidAmount()`: taken less refunds, without tests in production;
`coveredAmount()`: that and what is held). `paymentAmount()` is the whole total, whatever was paid. The record is paid when `paidAmount()` covers it; there is something to
pay while `coveredAmount()` does not. `hata_payment_url($payment)` is the address of the page.

## Providers

`Hata::payments()` (`PaymentProviders`) is a registry on the shared base ([admin-extensions](admin-extensions.md)); a site lists its own in
`hata.payments.providers`, a package calls `Hata::payments()->add(MyProvider::class)`. `php artisan hata:payment-provider FastPay` writes
`app/Hata/Payments/FastPayProvider.php` and lists it; it refuses a type that exists and prints the config's lines when the file has another shape.

A call of a provider is given `PaymentGateway::providerSettings()`: the stored settings and `test_mode`, for a service with a test address of its own.

Every provider has `type()`, `label()`, `schema()` (secrets as `password()` fields), `supports($currency)`, `start()`, `status()`. What else it can is an interface:

| Interface | For |
|---|---|
| `ReceivesNotices` | `notice()` proves the call is the service's and reads it, `acknowledge()` answers |
| `CompletesOnReturn` | the money is taken when the buyer comes back |
| `HoldsPayments`, `RefundsPayments` | the money is held, given back; whole or in part |
| `CancelsAttempts` | an unpaid invoice is withdrawn |
| `ChecksSettings` | "Check the connection" |
| `TakesReceiptLines` | the goods go along for a receipt, once the gateway's switch is on |

A `PaymentFailed` is a clear no; `unanswered: true` and any other exception mean that it may have been done. Of an exception only the class is logged.
`Hata\Testing\PaymentProviderContract` holds what every provider's test should check.

**monobank** (`MonobankProvider`; not yet tried against monobank itself with a token, see the design's "Changes"): hryvnia; invoices of a day, holds of nine days, part captures and refunds, receipt lines; notices are signed with a key that is
fetched and kept 30 days. A test token goes with the test mode, or test money counts as real (the field says so).

**WayForPay** (`WayForPayProvider`): hryvnia; a `Purchase` order of a day, asked for as an address (`behavior=offline`), so a second press opens the same page; holds of
twenty days (`AUTH`, `SETTLE`), part captures and refunds (`REFUND`, also the release of a hold); everything is signed with HMAC-MD5. It withdraws no order, sends no
receipt lines. An order it does not know is answered as `Declined` with the code 1127, which is no refusal. "Check the connection" asks about an order there is not.
A notice's `refundAmount` is not signed, so it is not believed: money given back is asked for, and while
no total is counted the notice is answered 503. Statuses are read in any case; the codes 1100, 1131, 1132, 1134 and 1138 are never a refusal; an asked refund stays open
while the answer names no total.

**LiqPay** (`LiqPayProvider`; not yet tried against LiqPay with keys): UAH, USD, EUR; a signed form (`data`, `signature` with SHA-1, `version` 3) posted to the checkout, no
call to start; the same form is given again for ten minutes (`NextStep::$reuseUntil`), then a new order, as LiqPay may refuse one it has seen. Holds of seven days (`hold_completion`), part
captures; **refunds of the whole sum alone** (`refundsPart()` is false), as its status answer names no refunded sum; a part given back in its cabinet comes by notice
(`refund_amount`). A refund asked here stays open until the
order shows it (one that never arrived is closed by giving the money back in LiqPay's cabinet). `wait_accept` and `wait_lc` count as paid: the buyer's money is taken. The
order is asked about for its whole day, though its form goes stale after ten minutes. It withdraws no order, sends no receipt lines. A `sandbox_` key goes with the test mode.

**Stripe** (`StripeProvider`; not yet tried against Stripe with keys): a Checkout session of 23 hours, sent with the attempt's `reference` as `Idempotency-Key`; the
currencies whose decimals Stripe counts as ISO 4217 does (`ISK`, `UGX` and the three-decimal ones are not offered); cards alone (with Apple Pay and Google Pay); a key of the other mode (`_test_` on a live gateway, `_live_` on a test one) is refused before any call; holds of seven days (`capture_method=manual`), part
captures and refunds; `cancel()` expires the session. A notice is proven by `Stripe-Signature` (HMAC-SHA256, five minutes) and only says that something changed: the session
is then asked for, so events may come in any order. It is matched by `metadata.reference`, else by the payment intent's session; one of nothing here is answered 200. Without the
signing secret, which Stripe gives once the address is saved there, notices are refused. A refund counts once it is `succeeded`, and while one is `pending` the operation stays
open. Disputes do not arrive: they are seen in Stripe's dashboard. A `sk_test_` key goes with the test mode.

**PayPal** (`PayPalProvider`; not yet tried against PayPal with keys): an order per attempt, live three hours by our count, paid at PayPal; the money is taken or
held when the buyer comes back (`CompletesOnReturn`, idempotent through `PayPal-Request-Id`). No `UAH` (PayPal has none), no `HUF` or `TWD`. Holds count as three days, what
PayPal guarantees; part captures and refunds. It withdraws no order, sends no receipt lines; an order cancelled or changed here is simply never captured. Only immediate payment methods are asked for. An order not found is no news of an attempt with money. The token in the cache is encrypted. A test gateway
calls the sandbox. The access token is kept in the cache until shortly before it ends. A notice is verified by PayPal itself (the event sent back byte for byte, with
the webhook id); without that id notices are refused. It is matched by `custom_id`, else by the order. A `PENDING` refund leaves the operation open. A `sandbox` app's keys go
with the test mode.

**Paddle** (`PaddleProvider`; not yet tried against Paddle with keys): a merchant of record for **digital goods only**. A transaction of a day with one price of the
sum, the tax inside it (`tax_mode: internal`), its tax category a setting; paid in Paddle.js on the payment's page (`hata::payments.paddle`), which gets the client-side
token and no key. No holds, no receipt lines; `cancel()` cancels the transaction; refunds whole or a part (`adjustments`), counted once `approved`, open while
`pending_approval`; chargebacks count as refunds. A checkout with a discount or other goods than ours (the buyer's browser holds it) is recorded at what was paid and flagged `mismatch`; a refund of all the buyer paid counts as the whole price. A key or token of the other environment (`_sdbx_`/`test_` against `_live_`/`live_`) is refused before any call. A
notice is proven by `Paddle-Signature` (HMAC-SHA256, five minutes) and only says that something changed. The checkout has no Ukrainian: the browser's language is
taken. Paddle wants the default payment link set and the domain approved.

## Addresses

Under `hata.payments.path` (`pay`, a reserved segment that may not equal `hata.forms.path`):

| Address | What |
|---|---|
| `GET /pay/{token}` | the page (`hata::payments.page`, overridable) in the payment's language: sum, state, "Pay". Opening it starts nothing. Not indexed, not stored, no trackers |
| `POST /pay/{token}` | starts; ten in ten minutes for a payment and for a visitor |
| `GET /pay/{token}/return` | asks the service and shows the state; the query is never believed |
| `POST /pay/{token}/return` | the same for a service that comes back by POST: outside `web` (no CSRF token, no session), nothing in it is believed; leads to the GET |
| `POST /pay/notify/{key}` | notices, outside `web`: 403 not proven, 404 unknown (200 for an attempt of another gateway), 413 over 64 KB, 503 "send it again" |
| `/pay/test/…` | the test service's buttons; not in production |

In production a payment through a gateway in test mode is a 404 to all but who has `payment-gateways.edit`.

## Admin

Menu group `payments` (155): `payments` (10) and `payment-gateways` (20).

**Payments** (`PaymentResource`, `/admin/payments`): a read-only resource. The list: what for, sum with what was refunded, state with the flag, the
unconfirmed operation and "Test", gateway, date; tabs All, Need attention (flagged), Awaiting payment, Held, Paid, Closed; a filter by gateway. The card: the sum
and state, why a person must look, the link to copy while it can be paid, the attempts, the history (the latest hundred lines) and the details with a link to
the record (`Hata\Support\Admin\RecordLink`, shared with the forms' messages).

| Action | Shown when |
|---|---|
| Create payment (list) | always; without a usable gateway the dialog says what to do |
| Capture | held; asks how much where the service takes a part |
| Release | a hold |
| Refund | money is kept and the service refunds; asks how much where it can do a part, else gives back all |
| Ask the service | there was an attempt |
| Cancel payment | open and unpaid |

No money action is offered while an operation is unconfirmed. All need `payments.manage`. An unanswered call is told as "not confirmed yet", not as a failure.

"Create payment" offers gateways that are on, whose service is installed and, in production, that are not in test mode; the currencies that any of them takes, with the refusal of
the chosen gateway at the field; the mode only for a gateway that holds (for another it is `charge`, whatever was sent); the language where there are several. A sum
finer than the currency is refused. It then opens the card with the link.

**Payment gateways** (`PaymentGatewayResource`, `/admin/payment-gateways`): as channels: "Add gateway" with an action per service, the fields in a slide-over, a stored
secret never sent to the browser and kept when left empty. The switches: goods for a receipt (where the service takes them), test mode, take payments. The address for notices is
shown to copy once the gateway is saved, where the service sends them. "Check the connection" where it can be checked. Unreadable keys (another `APP_KEY`) and a service
no longer installed are shown in the list.

**Permissions:** `payments.view` (also who the bell warns), `payments.manage`, `payment-gateways.view|create|edit|delete`. The role `admin` has them.

**Cost** (queries, the bell's one included): the list 6 (the page, its count, the gateways, the tabs' counts, the filter's options), the card 5 to 7 (the
payment, gateway, attempts, history, the people in it, the record), the gateways 3; the same whatever the number of rows. The menu costs none.

## The check

`hata:payments-check`, every five minutes: asks about open attempts (until a day after their end), cancelled ones that were opened (until their end), unconfirmed operations and holds past their end, 50 a run, the longest unasked first (younger than
an hour at every run, else once an hour); and warns under the bell, once and with a link to the card, of a hold that ends within a day. It needs cron.

## The feature `payments`

On by default ([features](features.md)). Off, nothing new is started; notices, captures and refunds work. The two pages then show a notice (`PaymentsOffWidget`).

## Tests

`tests/Feature/Payments` (the domain, the pages, the notices, the check, monobank, the contract), `tests/Feature/Admin/PaymentResourceTest.php`,
`PaymentGatewayResourceTest.php`, `tests/Feature/Console/MakePaymentProviderTest.php`.
