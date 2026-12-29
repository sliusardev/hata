# Online payments

Status: designed, awaiting the owner's approval. Targets: Hata v0.52.0 and v0.53.0, then hata-shop.

## Why

Any shop, and any other site (bookings, courses, donations), needs to take money online, and must be able to get more
providers over time. First: monobank, WayForPay, LiqPay. A provider is a self-contained class; neither the core's
payment code nor the shop knows anything particular about one.

**Goals:** add a provider by writing one class and registering it; never mark unpaid money as paid; never lose a payment
that happened; the manager sees and does everything with the money in the admin.

**Non-goals (now):** subscriptions and recurring charges, saved cards, card fields on our pages, splitting a payment
between recipients, paying one order in instalments of our own, a PRRO of our own, currency conversion.

**Anti-goals:** card data passing through the site; "paid" set by the buyer's return; a shop-specific word in the core.

## Approaches

| Way | For | Against |
|---|---|---|
| A. In hata-shop | quickest | sites without a shop get nothing |
| **B. In Hata's core, as channels** (chosen, owner 2026-12-29) | any record can be paid for | the core grows |
| C. A package `hata-payments` | as B, smaller core | another repository and releases |

Omnipay and Payum were not taken: one more layer over three small HTTP APIs.

## The core: `Hata\Payments`

### Provider

A class registered as a channel is (`Hata::payments()->add(MyProvider::class)`, `hata:payment-provider` writes one):

- `type()`, `label()`, `schema()` (its keys, secrets as `password()` fields), `currencies()`;
- `capabilities()`: `hold`, `partialCapture`, `partialRefund`, `receiptItems`, `holdDays`;
- `start(attempt, settings)`: where to send the buyer, a URL or a form to post;
- `notice(request, settings)`: checks the signature and says which attempt, what state, what amount; `acknowledge()` is
  the answer the provider wants;
- `status(attempt, settings)`;
- `capture(amount)`, `release()`, `refund(amount)`, only as far as the capabilities say.

The admin and a module offer only what the capabilities say.

### Connections

As channels: set up once in the admin ("Payment gateways"): name, provider, encrypted keys, on/off, a test-mode mark,
"Check the connection". Several of one provider are allowed (two legal entities). A provider `test` with a page of
"Pay" and "Refuse" buttons exists outside production only.

### What is paid

A model implements `Payable` and uses `HasPayments`: amount and currency, description, lines (for a receipt), language,
the buyer's email and phone, the address to come back to.

- `payments`: what is owed for a record: subject, amount in minor units, currency, mode (`charge` or `hold`), a
  permanent token, state, amounts captured and refunded.
- `payment_attempts`: each try at a provider: connection, our unique reference, the provider's id, state, expiry, test.
- `payment_events`: history: what, how much, who, the provider's code. No card data, no keys.

States: `pending` → `held` → `paid`; `released`, `failed`, `cancelled`; refunds are `refunded_amount` on a paid one. A
state only moves forward, whatever order notices come in.

A record hears of changes by the event `PaymentChanged`, raised once per change, after the transaction.

### Addresses

- `/pay/{token}`: the page of one payment, permanent. It starts a fresh attempt when visited, so a link sent in a letter
  does not expire with the provider's invoice. Paid, held or cancelled: it says so and starts nothing.
- `/pay/{token}/return`: asks the provider, shows the state, leads back to the record. Never trusts the query.
- `POST /pay/notify/{connection}`: the providers' notices, without the `web` middleware.

### Trust

1. The signature is checked; a wrong one changes nothing.
2. The amount and the currency must equal ours; otherwise the payment is flagged for a person, not marked paid.
3. The row is locked; a repeated notice changes nothing.
4. `hata:payments-check` (scheduled) asks the provider about attempts still pending, for lost notices, up to their expiry.
5. A second success for one payment (two tabs) is recorded and flagged "paid twice" for a refund.
6. Capture and refund are written as started before the call, so an unanswered one is checked, never blindly repeated.
7. Starting attempts is rate-limited.

A test-mode payment is marked so everywhere.

### Admin

"Payments" (read-only list and card with the history): "Capture", "Release", "Refund" (amount, confirmation), "Ask the
provider". Permissions `payments.view`, `payments.manage` (moves money), `payment-gateways.*`. A warning a day before a
hold expires. The feature `payments` (on by default) stops new attempts when off; notices and refunds still work.

## The shop (hata-shop)

Each switched-on connection is a payment method beside the three offline ones, with the owner's name and words for it.
When the money is taken is a setting of the method:

| Setting | How it goes |
|---|---|
| At checkout | the order is stored, the buyer goes to the provider |
| Hold at checkout | money is blocked; "Confirm" captures it, "Cancel" releases it. Only for providers that hold |
| After confirmation | the manager confirms, the buyer gets the link by letter; the manager may also copy it |

- An order is stored before payment and never lost if the buyer leaves; it shows "awaiting payment", "held", "paid".
- The thank-you page, the letter and the account have "Pay".
- Goods changed after money was taken or held: the order shows the difference. A smaller total: capture less, or refund.
  A larger one: a second payment link for the difference. Nothing moves money by itself except capture on "Confirm" and
  release on "Cancel".
- Lines go to the provider for a receipt where the connection switches that on; a changed goods list is passed at capture.

## Order of work

1. v0.52.0: the core, monobank, the test provider.
2. v0.53.0: WayForPay, LiqPay (they prove the interface holds two other shapes: a signed form, a signed answer).
3. hata-shop.

## Provider facts (official pages, read 2026-12-29; check again while building)

| | monobank | WayForPay | LiqPay |
|---|---|---|---|
| Start | `invoice/create` → `pageUrl` | `Purchase` form (`behavior=offline` gives a URL) | checkout form `data` + `signature` |
| Notice | `x-sign` ECDSA over the body; 200; 3 retries; order not guaranteed | HMAC-MD5; signed "accept" answer; retries 4 days | signature over `data`; retries not documented |
| Hold | 9 days | 20 days by default | guaranteed 7 to 10 days |
| Capture / refund | `finalize`, `cancel`, partial | `SETTLE`, `REFUND`, partial | `hold_completion`, `refund`, partial |
| Test | test token | public test merchant | `sandbox_` keys |

LiqPay's pages disagree on the signature's hash (SHA-1 or SHA3-256): settle it against the sandbox.

Needed from the owner to try for real: a monobank test token, LiqPay sandbox keys. Whether a shop must issue fiscal
receipts is its accountant's answer.

## Left to the builder

Column types and indexes, class names beside those above, the pages' look (as Hata's), the check command's schedule.
