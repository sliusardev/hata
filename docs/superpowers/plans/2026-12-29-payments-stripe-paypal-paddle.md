# Stripe, PayPal and Paddle (v0.54.0) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** a site takes money through Stripe, PayPal and Paddle, with the same admin actions as through monobank.

**Architecture:** one provider class each in `Hata\Payments`, on the interfaces of v0.52.0. In all three a notice only says
*that* something changed: once it is proven, the provider answers with `status()`, so order and content of events do not
matter. The core changes in one place: a provider is told the gateway's test mode (Task 2).

**Tech Stack:** Laravel HTTP client through `Hata\Channels\OutgoingRequest`, `hash_hmac`; Paddle.js on the pay page;
Pest with `Http::fake()`.

**Spec:** [design](../specs/2026-12-29-payments-design.md) and [docs/specs/payments.md](../../specs/payments.md).
`MonobankProvider`, `WayForPayProvider` and their tests are the pattern.

## Global Constraints

- No new Composer or npm package, no new migration. Nothing in `Hata\Payments` outside a provider's class names a service.
- Money is an integer in minor units (`Currency::toMinor()` / `toMajor()`). No key, token, card or answer body in a log,
  an exception text or a table.
- Every text in `resources/lang/{en,uk}` in the same change. Spec, website guide and the design's "Changes" in the same
  commit as the code.
- A clear no (4xx, 408 aside) is `PaymentFailed`; no answer, a 5xx or an unreadable answer is `PaymentFailed::unanswered()`.
- Tests let no call leave the suite (`Http::preventStrayRequests()`).
- A notice that is proven but is about nothing of ours (the account serves other things too) is `null`: answered 200,
  nothing written. A call to the service that fails inside `notice()` stays unanswered, so it is answered 503.
- `refunded` is money the service has finished returning; a refund it still works on makes the notice `busy`.
- What could not be read in the documents is listed under "To confirm"; each is one place in the code.

## Review Focus

- A buyer approves at PayPal after the order was cancelled or its sum changed: no money is taken.
- A test gateway must never reach a live address, nor live keys the sandbox (PayPal, Paddle).
- A refund that waits for the service (Paddle's review, Stripe's `pending`) is not recorded as done, nor offered again.
- A notice about somebody else's payment on the same account: 200, nothing written.
- A currency whose decimals the service counts differently from ISO 4217 is not offered at all.

---

## Task 1: Stripe

**Files:**
- Create: `src/Payments/StripeProvider.php`, `tests/fixtures/Payments/StripeServer.php`,
  `tests/Feature/Payments/StripeProviderTest.php`
- Modify: `src/HataServiceProvider.php` (order 40), `resources/lang/{en,uk}/payments.php`, `docs/specs/payments.md`,
  `website/src/content/docs/data/payments.md`, the design

**Interfaces:**
- Produces: `StripeProvider implements PaymentProvider, ReceivesNotices, HoldsPayments, RefundsPayments,
  CancelsAttempts, ChecksSettings`; type `stripe`; settings `secret_key` (password, required), `webhook_secret`
  (password, **not** required: Stripe gives it only after the notice address is saved there).

**Facts** (docs.stripe.com, read 2026-12-29):

- API `https://api.stripe.com/v1/`, form-encoded, Basic auth (key, empty password), header
  `Stripe-Version: 2026-12-16.endive`.
- `supports()`: `UAH USD EUR GBP PLN CZK CHF SEK NOK DKK CAD AUD NZD JPY SGD HKD HUF RON`, a constant list: the ones
  whose decimals agree with ISO 4217.
- `holdDays()` 7. `capturesPart()`, `refundsPart()` true.
- Start: `POST checkout/sessions`, header `Idempotency-Key: <reference>`: `mode=payment`, one line
  (`price_data[currency]` lower case, `[unit_amount]` the minor units, `[product_data][name]` the description,
  `quantity` 1), `success_url` and `cancel_url` both the return address, `client_reference_id`, `metadata[reference]`,
  `payment_intent_data[metadata][reference]`, `payment_intent_data[capture_method]=manual` for a hold, `customer_email`
  when known, `locale` (Stripe's list, `uk` is not in it: else `auto`), `expires_at` now plus 23 hours.
  → `Redirect(url, id, expiresAt)`; no `id` or no `https://` url is unanswered.
- `status()`: `GET checkout/sessions/{external_id}?expand[]=payment_intent.latest_charge`. `amount` is `amount_total`,
  `currency` upper-cased, `data.payment_intent` is the intent's id.

  | Intent / session | State |
  |---|---|
  | intent `requires_capture` | held |
  | intent `succeeded` | paid, `captured` = `amount_received` |
  | intent `processing` | pending, busy |
  | intent `canceled`, attempt held | released |
  | session `expired` | expired |
  | session `complete`, `payment_status` `unpaid`, intent not above | pending, busy |
  | anything else | pending |

- Refunded: when `latest_charge.amount_refunded` > 0, `GET refunds?payment_intent=…&limit=100`; `refunded` is the sum
  of `succeeded`; any `pending` or `requires_action` makes it busy.
- `capture`: `POST payment_intents/{pi}/capture` `amount_to_capture`. `release`: `POST payment_intents/{pi}/cancel`.
  `refund`: `POST refunds` `payment_intent`, `amount`. `cancel`: `POST checkout/sessions/{id}/expire`.
- Notice: header `Stripe-Signature: t=…,v1=…[,v1=…]`; a `v1` must equal
  `hash_hmac('sha256', "$t.$body", $webhook_secret)` (`hash_equals`), `t` within 300 seconds. No stored secret is "not
  proven" (403). The attempt: `data.object.metadata.reference` or `client_reference_id`, else
  `data.object.payment_intent` matched to the session by `GET checkout/sessions?payment_intent=…`. No attempt: `null`.
  Else `status($attempt, $settings)`.
- `check()`: `GET balance`; 401 is `hata::payments.errors.keys`; 403 (a restricted key) passes.

- [ ] **Step 1: Write the fixture and the failing tests** (`StripeServer` in `WayForPayServer`'s shape: `KEY`
  `sk_test_hata`, `SECRET` `whsec_hata`, `session()`, `notify(..., ?string $signature, ?int $at)`, `sent()`):
  - contract: `assertPaymentProvider(..., secrets: ['secret_key', 'webhook_secret'], forged: ...)`
  - start: the sent body and headers as above; a hold sends `capture_method` `manual`; a second start calls nothing
  - states: each row of the table as a dataset through `Cashier::refresh()`
  - notice: a signed `checkout.session.completed` pays once, twice sent is one event; wrong secret, `t` 301 s old, and
    no stored secret are 403; an unknown reference is 200 and nothing written; a 500 from Stripe inside is 503
  - hold: capture 4000 of 10000 then `succeeded` with `amount_received` 4000 → paid, captured 4000, `flag` null;
    release → released
  - refund: a `pending` refund leaves the operation open after 11 minutes; `succeeded` gives refunded and no flag
  - `cancel` expires the session; `check()` as listed; `supports('ISK')` is false
- [ ] **Step 2:** `vendor/bin/pest tests/Feature/Payments/StripeProviderTest.php` → fails, class not found.
- [ ] **Step 3:** write the provider, register it, add the lines (hints: where the two keys are, the events to tick:
  `checkout.session.*`, `charge.refunded`, `refund.updated`, `refund.failed`, `payment_intent.canceled`;
  a test key goes with the test mode). A dispute is not in the list: a `Notice` cannot carry one without money moved,
  so it is seen in Stripe's cabinet (into the design's "Changes").
- [ ] **Step 4:** `vendor/bin/pest tests/Feature/Payments tests/Feature/Admin/PaymentGatewayResourceTest.php` and
  `vendor/bin/phpstan analyse src/Payments src/Models` → green. Admin tests that count providers are updated.
- [ ] **Step 5:** docs, commit `Payments: Stripe`.

## Task 2: the gateway's test mode, and PayPal

**Files:**
- Create: `src/Payments/PayPalProvider.php`, `tests/fixtures/Payments/PayPalServer.php`,
  `tests/Feature/Payments/PayPalProviderTest.php`
- Modify: `src/Models/PaymentGateway.php`, `src/Payments/Cashier.php` (`settingsOf`),
  `src/Http/Controllers/PaymentNoticeController.php`, `src/Resources/PaymentGatewayResource.php:256`,
  `src/Testing/PaymentProviderContract.php` if it builds settings, `src/HataServiceProvider.php` (order 50), lang, docs

**Interfaces:**
- Produces: `PaymentGateway::providerSettings(): array<string, mixed>` = `readSettings()` plus `'test_mode' => bool`.
  Every call of a provider takes its settings from it; the forms keep `readSettings()`, so the key is never stored.
  Task 3 reads `$settings['test_mode']`.
- Produces: `PayPalProvider implements PaymentProvider, ReceivesNotices, CompletesOnReturn, HoldsPayments,
  RefundsPayments, ChecksSettings`; type `paypal`; settings `client_id`, `client_secret` (password), `webhook_id`
  (not required, as Stripe's secret). It cannot withdraw an order: no `CancelsAttempts`.

**Facts** (developer.paypal.com, read 2026-12-29):

- Base `https://api-m.sandbox.paypal.com` when `test_mode`, else `https://api-m.paypal.com`. Token:
  `POST /v1/oauth2/token` `grant_type=client_credentials`, Basic; cached under a hash of base, id and secret for
  `expires_in` less 60 seconds; never stored elsewhere.
- `supports()`: `AUD CAD CHF CZK DKK EUR GBP HKD ILS JPY MXN NOK NZD PHP PLN SEK SGD THB USD`. No `HUF`, `TWD`: PayPal
  takes them whole. No `UAH`: PayPal has none.
- **`holdDays()` 3** (my call: PayPal guarantees three days, though an authorization lives 29; the warning comes in
  time to capture for certain). `capturesPart()`, `refundsPart()` true.
- Start: `POST /v2/checkout/orders`, header `PayPal-Request-Id: <reference>`: `intent` `CAPTURE` or `AUTHORIZE`, one
  `purchase_units` (`custom_id` the reference, `description` cut to 127, `amount` `{currency_code, value}` as a string),
  `payment_source.paypal.experience_context` (`return_url`, `cancel_url` both the return address, `user_action`
  `PAY_NOW`, `shipping_preference` `NO_SHIPPING`). The link with `rel` `payer-action` or `approve` →
  `Redirect(url, id, now plus 3 hours)`.
- `complete()`: first `GET /v2/checkout/orders/{id}`. `APPROVED` → `POST …/capture` or `…/authorize` with
  `PayPal-Request-Id: <reference>-complete`; a `422` (`INSTRUMENT_DECLINED` and the like) is a refusal carrying
  `details.0.issue`. Any other status is read as `status()`; not approved is pending. The return's query is not read.
- `status()`: the same GET. `amount` is the unit's; `data` keeps `authorization_id`, `capture_id`. Read from
  `purchase_units.0.payments`:

  | Found | State |
  |---|---|
  | capture `COMPLETED`, `PARTIALLY_REFUNDED`, `REFUNDED` | paid, `captured` their sum |
  | capture `PENDING` | pending, busy |
  | capture `DECLINED`, `FAILED` | failed |
  | authorization `CREATED` | held |
  | authorization `PENDING` | pending, busy |
  | authorization `DENIED` | failed |
  | authorization `VOIDED` | released |
  | none; 404 | cancelled for a cancelled attempt, expired past `expires_at`, else pending |

  `refunded`: the sum of `payments.refunds` `COMPLETED`; a capture `REFUNDED` with none listed is all of it; a
  `PENDING` refund is busy.
- `capture`: `POST /v2/payments/authorizations/{id}/capture` `amount`, `final_capture` true. `release`: `…/void`.
  `refund`: `POST /v2/payments/captures/{id}/refund` `amount`, `custom_id` the reference,
  `PayPal-Request-Id: <reference>-refund-<refunded so far>-<amount>`.
- Notice: `POST /v1/notifications/verify-webhook-signature` with `auth_algo`, `cert_url`, `transmission_id`,
  `transmission_sig`, `transmission_time` (headers `PAYPAL-*`), `webhook_id` and `webhook_event` **as the very bytes
  received** (put into the JSON as a string, not decoded and encoded again). Only `SUCCESS` proves. Attempt:
  `resource.custom_id`, else `resource.purchase_units.0.custom_id`, else
  `resource.supplementary_data.related_ids.order_id` by `external_id`. Then `status()`.
- `check()`: a token asked for past the cache; 401 is the keys error.

- [ ] **Step 1: Write the failing test of `providerSettings()`** in `PayPalProviderTest`: a gateway in test mode calls
  the sandbox host at start, on the return and at "Check the connection"; a live one calls `api-m.paypal.com`; the
  stored settings hold no `test_mode`.
- [ ] **Step 2:** add `providerSettings()` and use it at the four call sites.
- [ ] **Step 3: Write the fixture and the failing tests:**
  - contract: `secrets: ['client_secret']`, forged: a notice PayPal answers `FAILURE`
  - start: the body and `PayPal-Request-Id` as above; two starts ask for one token
  - return: `APPROVED` captures once and pays; a second return calls no capture; not approved stays pending; a 422
    shows the refusal and the buyer may press "Pay" again
  - **an order cancelled, or its sum changed, before the return: no capture request is sent**
  - states: each row of the table, through `Cashier::refresh()`
  - hold: `authorize`, held; capture 4000 → paid, captured 4000, no flag; release → `void`, released
  - refund of a part; a `PENDING` one leaves the operation open
  - notice: verified pays; `FAILURE` 403; a network error 503; unknown `custom_id` 200 and nothing written; the body
    sent for verification contains the received one byte for byte
- [ ] **Step 4:** run → fails; write the provider, register it, add the lines (hints: a sandbox app's keys go with the
  test mode; the webhook id is shown after the address is added there). Run → green, with phpstan as in Task 1.
- [ ] **Step 5:** docs, commit `Payments: PayPal`.

## Task 3: Paddle

**Files:**
- Create: `src/Payments/PaddleProvider.php`, `resources/views/payments/paddle.blade.php`,
  `tests/fixtures/Payments/PaddleServer.php`, `tests/Feature/Payments/PaddleProviderTest.php`
- Modify: `src/HataServiceProvider.php` (order 60), lang, docs

**Interfaces:**
- Consumes: `$settings['test_mode']`.
- Produces: `PaddleProvider implements PaymentProvider, ReceivesNotices, RefundsPayments, CancelsAttempts,
  ChecksSettings`; type `paddle`; settings `api_key` (password), `client_token`, `webhook_secret` (password, not
  required), `tax_category` (`Select`, default `digital-goods`: also `saas`, `ebooks`, `software-programming-services`,
  `website-hosting`, `training-services`, `standard`). Paddle holds no money for us.

**Facts** (developer.paddle.com, read 2026-12-29):

- Base `https://sandbox-api.paddle.com` when `test_mode`, else `https://api.paddle.com`; JSON, `Bearer`,
  `Paddle-Version: 1`. A key that names the other environment (`_sdbx_` / `_live_`), or a client token (`test_` /
  `live_`), is refused before any call: `hata::payments.errors.keys`.
- `supports()`: `USD EUR GBP JPY AUD CAD CHF HKD SGD SEK ARS BRL CLP CNY COP CZK DKK HUF ILS INR KRW MXN NOK NZD PEN
  PLN RUB THB TRY TWD UAH VND ZAR`.
- Start: `POST /transactions`: one item, `quantity` 1, `price` {`description`, `unit_price` {`amount` the minor units
  as a string, `currency_code`}, **`tax_mode` `internal`** (the buyer pays exactly the sum on our page; the design
  said the tax comes on top), `quantity` 1 to 1, `product` {`name`, `tax_category`}}; `custom_data.reference`.
  Names are cut to Paddle's limits (price name 150, product name 200, description 500). →
  `ProviderView('hata::payments.paddle', [transaction, token, sandbox, locale, returnUrl], txn id, now plus a day)`.
- The view: loads `https://cdn.paddle.com/paddle/v2/paddle.js`, `Paddle.Environment.set('sandbox')` when so,
  `Paddle.Initialize({token})`, `Paddle.Checkout.open({transactionId, settings: {successUrl, locale,
  showAddDiscounts: false, allowDiscountRemoval: false}})`, and a button that opens it again. `locale`: Paddle's list,
  else left out. Values go in with `@js`.
- `status()`: `GET /transactions/{external_id}`. `amount` is `items.0.price.unit_price.amount`, `currency`
  `currency_code`, `charged` `details.totals.grand_total`. `paid`, `completed` → paid, `captured` = `amount` (my call:
  the price is what we asked, whatever Paddle counts inside it); `billed` → pending, busy; `canceled` → cancelled;
  `draft`, `ready`, `past_due` → pending.
- Refunded: for a paid one, `GET /adjustments?transaction_id=…&per_page=50`; the sum of `totals.total` of `approved`
  `refund` and `chargeback`; a `pending_approval` refund is busy.
- `refund`: `POST /adjustments` `action` `refund`, `transaction_id`, `reason`; the whole sum with nothing returned
  before is `type` `full`; else `type` `partial`, `tax_mode` `internal`, `items` [{`item_id`
  `details.line_items.0.id`, `type` `partial`, `amount`}].
- `cancel`: `PATCH /transactions/{id}` `{"status":"canceled"}`.
- Notice: header `Paddle-Signature: ts=…;h1=…[;h1=…]`; `hash_hmac('sha256', "$ts:$body", $webhook_secret)`, `ts`
  within 300 seconds (Paddle's libraries take 5; the state is asked anyway, so a replay changes nothing). Attempt:
  `data.custom_data.reference`, else `data.transaction_id` or `data.id` by `external_id`. Then `status()`.
- `check()`: `GET /event-types`; 401, 403 are the keys error.

- [ ] **Step 1: Write the fixture and the failing tests:**
  - contract: `secrets: ['api_key', 'webhook_secret']`
  - start: the body as above; the pay page holds the script, the transaction id and the client token, **and not the API
    key or the webhook secret**; a test gateway sets `sandbox`, a live one does not
  - a sandbox key on a live gateway calls nothing and fails with the keys error
  - states: each status through `Cashier::refresh()`; `grand_total` other than the price still pays, `charged` kept
  - refund: full and partial bodies; `pending_approval` leaves the operation open after 11 minutes; `approved` settles
    it; `rejected` after 10 minutes is "not done"; a `chargeback` nobody asked for is flagged `unasked`
  - notice: `transaction.completed` pays once; `adjustment.updated` is found by `transaction_id`; wrong or old
    signature 403; somebody else's transaction 200
  - `cancel` sends the PATCH; `check()` as listed
- [ ] **Step 2:** `vendor/bin/pest tests/Feature/Payments/PaddleProviderTest.php` → fails, class not found.
- [ ] **Step 3:** write the provider and the view, register, add the lines. The label says "digital goods only"; the
  hint: set the default payment link and approve the site's domain in Paddle, or no transaction opens.
- [ ] **Step 4:** tests and phpstan as in Task 1 → green.
- [ ] **Step 5:** docs, commit `Payments: Paddle`.

## Before the release

- [ ] A look at the three gateway forms and the Paddle pay page on desktop, phone and dark in hata-demo.
- [ ] `composer test`; MySQL, PostgreSQL and browser suites.
- [ ] One final review of the branch on the most capable model; fix what it finds.
- [ ] ASK for merge, push, tag v0.54.0.

## To confirm with the services (into the design's "Changes")

None of the three is tried against the real service until there are test keys (Stripe test keys, a PayPal sandbox app,
a Paddle sandbox account).

| Service | What |
|---|---|
| Stripe | `UAH` is taken as a presentment currency; `expand[]` as written; which events carry `metadata.reference` |
| PayPal | how long an order may be approved; where `GET` lists refunds; `custom_id` on captures and refunds; the event names to tick; whether a Ukrainian business may receive money |
| Paddle | the shape of `details.line_items` and `items` in the answer; whether a transaction without a customer opens in Checkout; the minimum of each currency |
