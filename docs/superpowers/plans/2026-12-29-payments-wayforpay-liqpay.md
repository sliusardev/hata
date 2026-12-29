# WayForPay and LiqPay (v0.53.0) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** a site takes money through WayForPay and LiqPay, with the same admin actions as through monobank.

**Architecture:** one provider class each in `Hata\Payments`, on the interfaces of v0.52.0, registered beside monobank.
The core (`Cashier`, pages, admin, tables) does not change, apart from one method moved onto `PaymentAttempt`.

**Tech Stack:** Laravel HTTP client through `Hata\Channels\OutgoingRequest`, `hash_hmac`, `sha1`; Pest with `Http::fake()`.

**Spec:** [design](../specs/2026-12-29-payments-design.md) and [docs/specs/payments.md](../../specs/payments.md).
`MonobankProvider` and its test are the pattern.

## Global Constraints

- No new Composer package, no new migration. Nothing in `Hata\Payments` outside a provider's class names a service.
- Money is an integer in minor units (`Currency::toMinor()` / `toMajor()`). No key, card or answer body in a log, an
  exception text or a table.
- Every text in `resources/lang/{en,uk}` in the same change. Spec, website guide and the design's "Changes" in the same
  commit as the code.
- A clear no is `PaymentFailed`; no answer, a 5xx or an answer that cannot be read is `PaymentFailed::unanswered()`.
- Tests let no call leave the suite (`Http::preventStrayRequests()`).
- What the services' documents leave open is listed under "To confirm"; each is one place in the code.

## Review Focus

- A notice names the sum as `100`, `100.0` or `"100.00"`: the signature still fits and the sum is 10000.
- A partial capture, then the service reports the smaller sum as the invoice's amount: paid, not flagged "wrong sum".
- The service says it does not know the order (the buyer never opened its page): pending, no error at every check;
  for a cancelled attempt, cancelled.
- A refund the site cannot see the sum of must never be recorded as "not done" and offered again.
- A wrong secret key: "Check the connection" says so, a notice is 403, nothing is written.

---

## Task 1: WayForPay

**Files:**
- Create: `src/Payments/WayForPayProvider.php`, `tests/fixtures/Payments/WayForPayServer.php`,
  `tests/Feature/Payments/WayForPayProviderTest.php`
- Modify: `src/HataServiceProvider.php:338` (order 20), `src/Models/PaymentAttempt.php`, `src/Payments/MonobankProvider.php`,
  `resources/lang/{en,uk}/payments.php`, `docs/specs/payments.md`, `website/src/content/docs/data/payments.md`, the design

**Interfaces:**
- Produces: `PaymentAttempt::wasTaken(): bool` (moved from `MonobankProvider::wasTaken()`: state is `Paid`, or the
  payment's mode is `Charge`; LiqPay uses it). `WayForPayProvider implements PaymentProvider, ReceivesNotices,
  HoldsPayments, RefundsPayments, CancelsAttempts, ChecksSettings`; type `wayforpay`; settings `merchant_account`
  (text), `secret_key` (password).

**Facts** (wiki.wayforpay.com, pages 852102, 852113, 852115, 852117, 852131, 1737356, read 2026-12-29):

- Signature: lowercase hex `hash_hmac('md5', implode(';', $values), $secret_key)`, over the strings as sent.
- `supports()`: `UAH` alone. `holdDays()` 20. `capturesPart()`, `refundsPart()` true.
- Start: form-encoded `POST https://secure.wayforpay.com/pay?behavior=offline` → `{"url": "https://…"}` → `Redirect`, so
  that a second press opens the same order. Fields: `merchantAccount`, `merchantDomainName` (host of `returnUrl`),
  `merchantTransactionSecureType` `AUTO`, `merchantTransactionType` `AUTH` (hold) or `SALE`, `merchantSignature`,
  `apiVersion` 1, `orderReference` (ours), `orderDate` (unix time), `amount` (`10.00` for 1000), `currency`,
  `productName[]`, `productCount[]`, `productPrice[]` (one item: the description, 1, the amount), `returnUrl`,
  `serviceUrl`, `language` (`UA`, `EN`, `PL`, `RU`, else `AUTO`), `orderLifetime` 86400, `holdTimeout` 1728000 (hold),
  `clientEmail`, `clientPhone` when known. `expiresAt`: now plus a day.
- Request signature: `merchantAccount;merchantDomainName;orderReference;orderDate;amount;currency;` names; counts; prices.
- Other calls: JSON `POST https://api.wayforpay.com/api`, `apiVersion` 1.
  - `CHECK_STATUS`: signed `merchantAccount;orderReference`.
  - `SETTLE` (capture, also a part), `REFUND` (refund, and release with the whole sum; needs `comment`): signed
    `merchantAccount;orderReference;amount;currency`.
  - `REMOVE_INVOICE` (cancel): signed `merchantAccount;orderReference`.
- Done: `reasonCode` 1100, or for `REFUND` `transactionStatus` `Refunded`, `Voided` or `RefundInProcessing`. 1131
  (in processing) is unanswered; any other code is a refusal carrying the code.
- Notice: JSON body; `merchantSignature` over
  `merchantAccount;orderReference;amount;currency;authCode;cardPan;transactionStatus;reasonCode`, compared with
  `hash_equals`. `merchantAccount` must be the gateway's.
- `acknowledge()`: `{"orderReference","status":"accept","time","signature"}`, signed `orderReference;status;time`.
- `transactionStatus`: `inProcessing`, `Pending` → pending, `busy`; `WaitingAuthComplete` → held; `Approved` → paid;
  `Expired` → expired (released when the attempt is held); `Declined` → failed; `Refunded`, `Voided` → paid with
  `refunded` when `wasTaken()`, else released; `RefundInProcessing` → the attempt's state, `busy`; anything else null.
- `refunded` is `refundAmount`; `Refunded` without it is all that was captured. A notice of `Refunded`/`Voided` on taken
  money does not carry `refundAmount`: `notice()` then asks `CHECK_STATUS` and returns that answer.
- Capture: `captured` is the reported `amount` when the attempt is held and it is less than the attempt's, and then the
  notice's own `amount` is null; else `captured` null.
- Order not found (`reasonCode` 1127) in `status()`: cancelled for a cancelled attempt, else pending.
- `check()`: `CHECK_STATUS` of a reference that does not exist; 1113 is `hata::payments.errors.keys`, 1127 or 1100 pass.

- [ ] **Step 1: Write the fixture and the failing tests.** `WayForPayServer` is `MonobankServer`'s shape: `ACCOUNT`
  `test_merch`, `SECRET` `secret-key`, `$answers` by `transactionType` (and `purchase`), `sign(array $values)`,
  `order(PaymentAttempt, string $status, ...$more)`, `notify(TestCase, PaymentGateway, array $order, ?string $signature)`,
  `sent(string $call)`. Tests, one `it()` each, asserting:
  - contract: `types()` holds `wayforpay`; `assertPaymentProvider(..., secrets: ['secret_key'], forged: ...)`
  - start: the body equals the list above and its signature equals `sign()` of the listed order; a hold sends `AUTH`
    and `holdTimeout`; a second `start()` sends nothing and returns the same URL; an answer with no URL is unanswered
  - notice: `Approved` pays once and twice-sent stays one event; the response verifies as `accept`; a wrong signature or
    another `merchantAccount` is 403; amounts `100`, `100.0` and `"100.00"` each pay 10000
  - states: each line of `transactionStatus` above, as a dataset, through `Cashier::refresh()`
  - hold: capture of 4000 of 10000 sends `SETTLE` `40.00`; status then `Approved` with `amount` 40, and again with 100,
    each gives `paid`, captured 4000, `flag` null; release sends `REFUND` of the whole and gives `released`
  - refund of a part: `refundAmount` 30 gives refunded 3000, state `paid`, no operation left
  - not found: pending attempt stays pending without a failure; cancelled stays cancelled
  - `cancel` sends `REMOVE_INVOICE`; `check()` throws the keys error on 1113 and passes on 1127
  - a `ConnectionException` at `REFUND` leaves the operation open
- [ ] **Step 2:** `vendor/bin/pest tests/Feature/Payments/WayForPayProviderTest.php` → fails, class not found.
- [ ] **Step 3:** move `wasTaken()`, write the provider, register it, add the lines (label `WayForPay`, two fields, the
  hint names the test merchant of the documents and that the test mode goes on with it).
- [ ] **Step 4:** `vendor/bin/pest tests/Feature/Payments tests/Feature/Admin/PaymentGatewayResourceTest.php` and
  `vendor/bin/phpstan analyse src/Payments src/Models` → green. Admin tests that count providers are updated.
- [ ] **Step 5: Try the real test merchant** (`test_merch_n1`, the public key of page 852472; invented goods, no buyer's
  data) with a script in the scratchpad: `check()`, the offline start, `CHECK_STATUS` of the order it made. Write what
  differs from the facts into the design's "Changes" and fix it, test first.
- [ ] **Step 6:** docs (spec "Providers" paragraph, website guide, design "Changes"), commit `Payments: WayForPay`.

## Task 2: LiqPay

**Files:**
- Create: `src/Payments/LiqPayProvider.php`, `tests/fixtures/Payments/LiqPayServer.php`,
  `tests/Feature/Payments/LiqPayProviderTest.php`
- Modify: `src/HataServiceProvider.php` (order 30), `resources/lang/{en,uk}/payments.php`, `docs/specs/payments.md`,
  `website/src/content/docs/data/payments.md`, the design

**Interfaces:**
- Consumes: `PaymentAttempt::wasTaken()`.
- Produces: `LiqPayProvider implements PaymentProvider, ReceivesNotices, HoldsPayments, RefundsPayments,
  ChecksSettings`; type `liqpay`; settings `public_key` (text), `private_key` (password).

**Facts** (liqpay.ua/uk/doc and github.com/liqpay/sdk-php, read 2026-12-29):

- `data` = base64 of the JSON; `signature` = `base64_encode(sha1($private.$data.$private, true))`, `version` 3, as the
  official SDKs sign. (The documents' prose says SHA3-256 and version 7: see "To confirm".)
- `supports()`: `UAH`, `USD`, `EUR`. `holdDays()` 7. `capturesPart()` true. **`refundsPart()` false**: the status answer
  does not name the refunded sum, so a part refunded would look like nothing done.
- Start: `FormPost('https://www.liqpay.ua/api/3/checkout', ['data','signature'])`, no call to the service. Data:
  `version`, `public_key`, `action` `pay` or `hold`, `amount` (number), `currency`, `description`, `order_id` (ours),
  `language` (`uk`, else `en`), `result_url`, `server_url`, `expired_date` (UTC, `Y-m-d H:i:s`, now plus a day),
  `sender_email` when known. `expiresAt` of the step: **now plus 10 minutes**, as LiqPay may refuse an `order_id` it
  has seen; after that a press makes a new attempt.
- Calls: form-encoded `POST https://www.liqpay.ua/api/request` with `data`, `signature`; actions `status`,
  `hold_completion` (`order_id`, `amount`), `refund` (`order_id`, `amount`; also releases a hold). `result` `error`
  is a refusal carrying `err_code`.
- Notice: form fields `data`, `signature` (`hash_equals`); `public_key` inside must be the gateway's; answer 200.
- `status`: `success`, `wait_compensation` → paid; `hold_wait` → held; `failure`, `error`, `try_again` → failed;
  `reversed` → paid with `refunded` (`refund_amount`, else all captured) when `wasTaken()`, else released;
  `wait_reserve` → the attempt's state, `busy`; `processing`, `wait_secure` → pending, `busy`; `invoice_wait`,
  `cash_wait`, `prepared`, `wait_accept`, `wait_lc`, `wait_card`, `wait_sender`, `wait_qr` and any `*_verify` →
  pending; anything else null. A `refund` answered with `wait_amount` true is `busy` until `reversed`.
- `captured` as WayForPay's: the reported `amount` only when the attempt is held and it is less than the attempt's.
- `err_code` `payment_not_found` in `status()`: cancelled for a cancelled attempt, else pending.
- `check()`: `status` of an order that does not exist; `invalid_signature`, `err_signature`, `public_key_not_found` are
  the keys error; `payment_not_found` passes.

- [ ] **Step 1: Write the fixture and the failing tests.** `LiqPayServer`: `PUBLIC` `sandbox_i1`, `PRIVATE`
  `sandbox_secret`, `$answers` by `action`, `pack(array $data): array{data, signature}`, `order(...)`, `notify(...)`,
  `sent(string $action)`. Tests asserting:
  - contract: `assertPaymentProvider(..., secrets: ['private_key'], forged: ...)`; takes `UAH`, `USD`, `EUR`, not `PLN`
  - start: a `FormPost` to the checkout, the decoded `data` equals the list above, no HTTP call; a second start within
    10 minutes is the same step, after 11 a new attempt with another `order_id`
  - notice: `success` pays once; wrong signature or another `public_key` is 403; `amount` `100`, `100.0` pay 10000
  - states: every status above as a dataset through `Cashier::refresh()`
  - hold: capture 4000 sends `hold_completion` 40; status `success` with 40 and with 100 gives captured 4000, no flag
  - refund: of a part is refused (`cannot_refund_part`); of the whole sends `refund`, `reversed` gives refunded 10000;
    a notice of `reversed` with `refund_amount` 30 (made in LiqPay's cabinet) gives refunded 3000 and flag `unasked`
  - `wait_amount` true leaves the operation open after 11 minutes of `wait_reserve`
  - not found, and `check()`, as listed
- [ ] **Step 2:** `vendor/bin/pest tests/Feature/Payments/LiqPayProviderTest.php` → fails, class not found.
- [ ] **Step 3:** write the provider, register it, add the lines (the hint: keys from the cabinet, `sandbox_` keys go
  with the test mode).
- [ ] **Step 4:** the same commands as Task 1's Step 4 → green.
- [ ] **Step 5:** docs, commit `Payments: LiqPay`.

## Before the release

- [ ] A look at "Payment gateways" (both new forms, the FormPost pay page) on desktop, phone and dark in hata-demo.
- [ ] `composer test`; MySQL, PostgreSQL and browser suites.
- [ ] One final review of the branch on the most capable model; fix what it finds.
- [ ] ASK for merge, push, tag v0.53.0.

## To confirm with the services (into the design's "Changes")

| Service | What | How |
|---|---|---|
| WayForPay | the `amount` of `CHECK_STATUS` after a partial `SETTLE`; a partial `REFUND`; `REMOVE_INVOICE` of a `Purchase` order | the public test merchant, a paid order (test card needed) |
| WayForPay | where the buyer comes back by (GET or POST): both are handled | the same |
| LiqPay | SHA-1 with version 3 is accepted | owner's `sandbox_` keys |
| LiqPay | reuse of an unpaid `order_id`; `refund_amount` in `status` (then `refundsPart()` may be true); the answer for an unknown order | the same |
