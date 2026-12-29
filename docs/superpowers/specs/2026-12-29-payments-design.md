# Online payments

Status: released in v0.52.0 (the core, monobank, the test service); approved by the owner 2026-12-29; widened the same day on their word: the core takes any payment service, and
Stripe, PayPal and Paddle are in the order of work. Targets: Hata v0.52.0 to v0.54.0, then hata-shop.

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

A class registered as a channel is (`Hata::payments()->add(MyProvider::class)`, `hata:payment-provider` writes one).

**The core takes any payment service** (owner, 2026-12-29). A provider must do little, and says what else it can by the
interfaces it implements. A new ability later is a new interface: no provider written before it changes.

Every provider: `type()`, `label()`, `schema()` (its keys, secrets as `password()` fields), `supports(currency)`,
`start(attempt, settings)`, `status(attempt, settings)`.

| Interface | For |
|---|---|
| `ReceivesNotices` | the provider calls us: `notice()` proves it is theirs (a signature, or asking their API), `acknowledge()` answers. Without it the state is asked for |
| `CompletesOnReturn` | the money is taken only when our server says so after the buyer approves (PayPal) |
| `HoldsPayments` | `capture()`, `release()`, how many days, whether a part may be taken |
| `RefundsPayments` | `refund()`, whether in part; the answer may come days later, or be a refusal |
| `CancelsAttempts` | an unpaid invoice is withdrawn |
| `ChecksSettings` | "Check the connection" |
| `TakesReceiptLines` | the goods are sent for a receipt |

`start()` answers with one of: an address to go to, a form to post there, or **a view of the provider's own on our pay
page** (a script widget such as Paddle's, a QR code, written instructions). So a service that fits no usual shape still
fits.

- A notice address is given with every attempt and is also shown on the connection, for services that want it typed into
  their cabinet; a signing secret is then one of the keys.
- An attempt keeps the provider's own references (`data`), which capture and refund may need.
- Amounts are minor units by the currency's own number of decimals; a provider converts to what its API wants. A
  currency the provider does not support: it is not offered for that payment.
- A provider that adds tax on top (Paddle) reports the price we asked for as the amount, and the charged total beside it.
- A shared contract test that any provider, also a package's, runs against itself.

The admin and a module offer only what a provider can do.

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

Two sets of states (*my call* marks what the owner has not discussed):

- **Attempt:** `pending` → `held` → `paid`; `released`, `failed`, `expired`, `cancelled`.
- **Payment:** `pending` → `held` → `paid`; `released`, `cancelled`. A declined or expired attempt leaves the payment
  `pending`. Refunds are `refunded_amount` on a paid one.

A state moves forward only, whatever order notices come in, with one exception: **a verified success is always
recorded**, also after `cancelled`, `failed` or `expired`, and flagged for a refund.

- The connection and the mode are fixed when a payment is created; the buyer picks no provider on its page.
  A connection with payments cannot be deleted; switched off, it starts no attempts and still takes notices and refunds.
- Each attempt keeps its own amount; a notice is checked against it. When the sum owed changes, a `pending` payment
  follows it and its open attempts are cancelled, at the provider where it can. Money taken on an old one is recorded
  and the difference shown.
- A record is paid when its payments, less refunds, cover its total.
- A payment outlives its record and stores no buyer contacts, so erasing a buyer or a record leaves the money's history.
  The history keeps the record's description (an order's number).

A record hears of changes by the event `PaymentChanged`, raised once per change, after the transaction.

**A payment by hand** (owner, 2026-12-29), for a site that writes no code: "Create payment" in the admin takes the sum,
currency, what it is for, the gateway, the mode where the provider holds, and the language of the page. It has no record
behind it; the card gives the link to copy and send. It needs `payments.manage`.

### Addresses

- `/pay/{token}`: the page of one payment, permanent: the sum and a "Pay" button (*my call*: link previews and mail
  scanners open addresses, so opening creates nothing). The button reuses a live attempt of the same amount, else starts
  one, so a link does not expire with the provider's invoice. Paid, held, released or cancelled: it says so. Checkout may
  send the buyer to the provider straight away.
- `/pay/{token}/return`: asks the provider, shows the state, leads back to the record. Never trusts the query.
- `POST /pay/notify/{connection}`: the providers' notices, without the `web` middleware.

### Trust

1. The signature is checked; a wrong one changes nothing.
2. The amount and the currency must equal ours; otherwise the payment is flagged for a person, not marked paid.
3. The row is locked; a repeated notice changes nothing.
4. `hata:payments-check` (scheduled) asks the provider about pending attempts, holds near or past their end, and captures
   and refunds left unanswered. `status()` gives the state and the captured and refunded sums, so what was done in the
   provider's own cabinet is learnt from notices, this command and "Ask the provider". A chargeback is only flagged.
5. A second success for one payment (two tabs) is recorded and flagged "paid twice" for a refund.
6. Capture and refund are written as started before the call, so an unanswered one is checked, never blindly repeated.
7. Starting attempts is rate-limited.

A test-mode payment is marked so everywhere. **In production** a connection in test mode is offered only to who may edit
payment gateways, and its payments never count as money received (*my call*).

### Admin

Receipt lines carry name, quantity, unit price, sum, SKU and an optional tax code; `capture()` and `refund()` take
them optionally. "Send lines for a receipt" is a switch of the connection, for providers that can. A difference goes as
one line, "Additional payment for order N".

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
- **Capture and release** (*my call*): any move of a `new` order to a working status captures the smaller of the held sum
  and the total; any move to `cancelled` releases. The provider is called before the status changes and outside the
  locked transaction. A refusal leaves the status and shows why; no answer leaves the order with "capture being checked",
  and the check command finishes it. Cancelling also cancels open attempts.
- **Who** (*my call*): the permission to change orders is enough for capture and release that come with a status; the
  person is recorded. Refunds and capture or release by hand need `payments.manage`.
- **Messages** (*my call*): the team's message goes at placement as now, saying "awaiting payment", plus a new "payment
  received". A new buyer's letter "Pay for the order" is on by default, unlike other buyer letters: without it "After
  confirmation" does nothing. Email stays optional; without one the manager is told to copy the link.
- Unpaid orders are never cancelled by themselves. An order that looks like spam gets no payment link until confirmed.
- Goods changed after money was taken or held: the order shows the difference. A smaller total: capture less, or refund.
  A larger one: a second payment link for the difference. Nothing moves money by itself except capture on "Confirm" and
  release on "Cancel".
- Lines go to the provider for a receipt where the connection switches that on; a changed goods list is passed at capture.

## Order of work

Each release has its own plan, written after the one before it is out.

1. v0.52.0: the core, monobank, the test provider.
2. v0.53.0: WayForPay, LiqPay.
3. v0.54.0: Stripe, PayPal, Paddle.
4. hata-shop (it may start after v0.52.0).

### Who each one is for

| Provider | Limit (official pages, 2026-12-29) |
|---|---|
| monobank, WayForPay, LiqPay | Ukrainian sellers; hryvnia |
| Stripe | Ukraine is not among the countries on `stripe.com/global`: a company elsewhere is needed |
| PayPal | no hryvnia among its currencies; whether a Ukrainian business may receive is not yet confirmed |
| Paddle | **no physical goods, no human services apart from software** ([its help article](https://www.paddle.com/help/start/intro-to-paddle/what-am-i-not-allowed-to-sell-on-paddle)); for digital products only. It is the seller of record and counts tax |

The shop offers a gateway only for a currency it supports; Paddle's connection says it is for digital products.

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

## Changes

Each is what the builder chose where the design or the plan was silent or did not fit, with the reason.

### Task 1, the domain (2026-12-29)

- `Cashier::start()` gives a `NextStep` (`Redirect`, `FormPost` or `ProviderView`), not a `Redirect` alone: the page draws all three. The step is kept on
  the attempt, encrypted (`payment_attempts.next_step`), else a live attempt could not be given again.
- An attempt has its own `captured_amount` and `refunded_amount`, and the payment holds their sums: a provider reports totals of one invoice, and with money that
  came twice a refund must know which one it goes to. It also has `test` (as the design says, not the plan): a test paid after the gateway went live is still a test.
- One refund goes to one attempt, the latest that has as much; `Payment::refundable()` is the most one refund may give back.
- `operation` also has `operation_attempt_id` and `operation_at`. After the call the provider is asked at once. An answer that nothing was done is believed only
  10 minutes after the call (`Cashier::SETTLE_MINUTES`): earlier the provider may not know yet, and a second click would refund twice. `Notice::$busy` says that it still
  works on it, which leaves the operation open.
- A `PaymentFailed` from a provider is a clear no, and the operation is let go. Any other exception, or `unanswered: true`, leaves it open.
- `Cashier::complete(Payment, Request)` was added for `CompletesOnReturn`: `Cashier` is the only writer, and one request at a time may complete an attempt
  (`payment_attempts.returned_at`). For any other provider it is `refresh()`, so the return page calls it for all.
- `apply()` refuses an unknown attempt with `PaymentFailed` (`unknown_attempt`); a provider's `notice()` refuses a wrong signature in the same way.
- Wrong money (`mismatch`) leaves the payment pending with the sum recorded, so it can be refunded, and it cannot be paid again until then. In another currency no sum is
  counted, only the history has it. An amount or a currency the provider does not name is a mismatch too.
- The flag goes once the money it was about was given back or released; the history keeps it. A list of flagged payments is then a list of work.
- A payment keeps its currency: `request()` in another one cancels the pending payment and makes a new one, so late money is counted in the currency it came in.
- `request()` gives again only a payment with no money in it and no flag; beside one with money it makes another, which is how a difference is paid.
- A pending payment whose record is deleted or in the trash cannot be started.
- A cancelled attempt is withdrawn after the transaction. When the provider will not, it is asked at once: most likely it was paid.
- A provider is never called inside an open database transaction: `Cashier` throws a `LogicException`. `request()`, `create()` and `cancel()` may be called in one.
- Two presses of "Pay" are kept apart by a lock in the cache, as media are: the servers must share a cache. Without one there may be two attempts, and the second success is flagged.
- `payment_events.type` is the enum `PaymentEventType`. A user has no foreign key, as in `security_events`.
- `HoldsPayments` and the others only ask; what was done is read from `status()`. Sums only grow: a provider reports a refund once it is final.
- `ProviderView` calls its view's variables `viewData`, as `data` is the provider's references in every step.
- The switch "send lines for a receipt" is the key `send_lines` in the gateway's settings, off by default (`PaymentGateway::sendsLines()`). Lines that do not add up to the sum become one line.
- `config('hata.payments.path')` and `PaymentAddresses` came with this task, as an attempt is given both addresses; Task 2 puts the routes under them.
- `TestProvider` keeps its invoices in the cache; its page calls `pay()` or `refuse()` and gives the notice to `Cashier::apply()`. Its view `hata::payments.test` is Task 2's.
- The `password()` fields of a schema are found by `Hata\Support\Settings\SecretFields::in()`, taken out of `Channels`, as both kinds of connection need it.

### Task 2, the addresses, the check and monobank (2026-12-29)

- **monobank's receipt lines are confirmed.** The fields of `basketOrder` and of `items` are in the official API schema that the pages of
  https://monobank.ua/api-docs/acquiring load (the rendered pages leave them folded): `name`, `qty`, `sum` (of one piece) and `code` are required, `total` and `tax`
  (whole numbers) are optional, `items` has no `total`. So `MonobankProvider` implements `TakesReceiptLines`. `sum` times `qty` must be the line's sum: a discounted
  line that does not divide by its quantity goes as one piece named "Name × 3". Goods with no SKU get a code made of their name. A `tax` that is no number is left out.
  At a capture the lines go only when the sum differs from the invoice's, as the documents say.
- monobank's `finalAmount` is what is left **after refunds** (its schema: "changes after payment and refunds"), so the captured sum is `finalAmount` plus the successful
  cancellations, not `finalAmount` alone: else a payment first heard of after a partial refund would be flagged as a wrong sum.
- `reversed` is a hold given back or a charge returned, and the message does not say which: the attempt's own mode and state do, so for it (and `expired`, which monobank
  also says of a hold nobody took) `notice()` reads the attempt. When its list names no sum, all of the money went back.
- An invoice that was withdrawn may be unknown to monobank later: `NOT_FOUND` for a cancelled attempt is "cancelled", or no check of that payment could ever succeed.
- monobank's key is cached by its token, not by gateway and token: a provider is not told its gateway, and the key belongs to the token. While no key could be fetched a
  notice is answered 503, so that the service sends it again; a wrong signature is 403.
- Calls refused with 4xx are a clear no (408 aside); 5xx and a broken connection are "unanswered".
- `payments.checked_at` was added to the migration of Task 1, which no site has: without it the same fifty payments would be asked at every run. The command asks about what is
  younger than an hour at every run and about the rest once an hour, since monobank asks not to poll. A hold or an attempt with no end is given up after 30 days.
- The limits count presses of "Pay", also those that give a live attempt again. The return page asks the provider at most ten times in ten minutes for a payment, else it only
  shows the state: anyone with the address may reload it.
- In production a payment that would go through a gateway in test mode is a 404 to others as a whole, page and button; one really paid stays when its gateway
  goes into test mode later. `Cashier::start()` itself does not check this: a module that sends the buyer straight on must offer only gateways that are not in test mode.
- A buyer is told only the refusals that concern them (closed, off, being opened); the rest is one neutral sentence.
- The page is `Hata\Payments\PaymentPage`, and loads no trackers: its address is the buyer's own. The step of the test provider is a part inside that page.
- The check of `hata.forms.path` moved to `Hata\Support\PublicSite\PathSegment`, shared with `hata.payments.path`; the two may not be the same.
- `Payment::payable()` (was private in `Cashier`), `Payment::findByToken()` and `Currency::format()` were added, for the page and the admin.
- The bell's warning of a hold has no link yet: the payment's card is Task 3's.

### Task 3, the admin and the generator (2026-12-29)

- **"Cancel payment"** was added to the card: without it a payment made by hand with a wrong sum could be paid for ever by its link.
- Capture asks for a sum where the service takes a part; the design named one for the refund alone. A service that does only whole sums is asked nothing.
- "Ask the service" (the design's "Ask the provider") needs `payments.manage` too: it calls the service and writes to the history.
- An unanswered capture, release or refund is told as "not confirmed yet", and no other money action is offered until it is settled.
- "Create payment" lists the currencies that any usable gateway takes, and the chosen gateway's refusal stands at the field: Hata's select has a fixed list of options. For a gateway that
  cannot hold the mode is not shown and is `charge`. Gateways in test mode are left out in production for everybody, also for who may edit gateways.
- The money actions are on the card alone, not in the list's rows: a person sees the history first.
- The address for notices is in the gateway's Edit, as it has none before it is saved.
- The history shows the latest hundred lines.
- What the forms had of their own is now shared: `RecordLink` (a row's record with its link), `FeatureOffWidget`, and `MakeListedClass` under `hata:channel` and
  `hata:payment-provider`.
- `Currency` got `codes()`, `names()` (from ICU), `toMinor()` and `toMajor()`. A sum finer than its currency is refused, not rounded.
- The note of v0.52.0 in the package spec had been put under v0.33.0 by Task 2; it has a section of its own.

### Fixes after the final review (2026-12-29)

- `request()` asks for the record's sum less what is paid or held for it through any gateway and in any mode, and gives the payment that has the money when nothing is left. This
  replaces "beside one with money it makes another" of Task 1 where that one covers the sum. It returns rather than refuses: a caller that sends the buyer to the page needs no
  case of its own, the page says "held" or "paid", and `start()` refuses. `HasPayments::coveredAmount()` is the same sum for a "Pay" button.
- An open payment made earlier through another gateway or mode is left open, as before: a module that changes the method cancels the old one.
- `request()` locks all the payments of the record, with a locking read inside a caller's transaction. For a record made in the same request it does not: finding none would lock
  the place of the next one in MySQL, and two orders placed at once would deadlock.
- `complete()` checks again what `start()` checks. A gateway switched off meanwhile does not stop it: the buyer has already approved.
- The return by POST is outside the `web` group, not only without CSRF: the buyer comes from another site without the session's cookie, and a new session would sign them out.
  It answers 303 to the GET, which draws the page.
- The flag `unasked` marks a refund that nobody asked for here, so a chargeback is flagged as the design says; a provider does not tell the two apart. A refund of money already
  flagged is not marked again. One that was given up as "not done" and comes later is marked too. Nothing takes the flag off a payment that went back whole.
- A cancelled attempt that was opened is asked about until its end.
- `payments` is a panel's reserved id: `PanelPath` leaves out the routes named after the panel itself, so such a panel could have taken `/pay`.

### v0.53.0, WayForPay (2026-12-29)

Checked against the public test merchant (`test_merch_n1`), with no money paid:

- `CHECK_STATUS` of an order that does not exist answers `transactionStatus: Declined` with `reasonCode` 1127: the code is read first. A wrong key answers 1113 alone.
- An order nobody has paid yet is `InProcessing` (the documents write `inProcessing`), code 1131, both for `Purchase` in `SALE` and in `AUTH`.
- `REMOVE_INVOICE` answers "Order Not Found" for an order made by `Purchase`, so the provider is no `CancelsAttempts`. A cancelled payment's page lives its day at
  WayForPay, and money that comes is flagged `late`.
- `behavior=offline` answers `{"url": …}`.

Not yet seen, as it needs a paid order: the `amount` of `CHECK_STATUS` after a partial `SETTLE` (both readings give the captured sum), a partial `REFUND`, the fields of a
real notice and how sums are written in its signature, the method of the return.

### v0.53.0, LiqPay (2026-12-29)

Built from the documents and the official SDKs, **not tried against LiqPay**: there are no `sandbox_` keys yet.

- The documents' text says `sha3-256` and `version` 7, their code samples and the PHP and Python SDKs sign with SHA-1. SHA-1 and `version` 3 were taken.
- Refunds of a part are not offered: the `status` answer names no refunded sum, so a part given back would be recorded as not done and offered again.
- UAH, USD and EUR, not hryvnia alone as the table above has it.
- No `CancelsAttempts`: the documents cancel invoices alone, not orders of the checkout.
- No receipt lines: `rro_info` needs the goods' ids from LiqPay's own cabinet.

To confirm with keys: that SHA-1 is accepted; whether an unpaid `order_id` may be posted twice; the answer for an unknown order; whether `status` names
`refund_amount` (then `refundsPart()` may be true); whether a sandbox payment is `success` or a status of its own.

### v0.53.0, fixes after the final review (2026-12-29)

- `NextStep` got `reuseUntil` (the one change to the core): LiqPay's form goes stale after ten minutes, its order lives a day and is asked about as long.
- WayForPay's answers are read without regard to case (its `REFUND` example writes `refunded`); a code that says the money is being moved is never a refusal, so a refund is
  not offered twice. The unsigned `refundAmount` of a notice is ignored. The signature is also tried over the sum as written in the body.
- An accepted refund that the answers do not show stays open, for both. The way out of one that never happened is the service's cabinet, whose notice settles it.
- LiqPay's `wait_accept` and `wait_lc` are "paid": the money is taken; `try_again` is pending.

Left as they are: a WayForPay `Declined` order that is paid after all is learnt from its notice alone (retried for four days), not from the check; a WayForPay start refused
with a code is told as "no answer".

### v0.54.0, Stripe (2026-12-29)

Built from docs.stripe.com, **not tried against Stripe**: there are no test keys yet.

- A dispute is not asked for in notices: a `Notice` cannot carry one without money moved, so it is seen in Stripe's dashboard.
- Refunds are listed when the charge counts one, and also while a refund asked here is unconfirmed: a pending one may not be counted yet.
- A notice that comes before `start()` has stored the session takes its id from the event; an event with no session then is answered 503.
- A 409 (a call with the same key still in progress) is "no answer", as 408 is.

To confirm with keys: that `UAH` is taken as a presentment currency; `expand[]` as written; which events carry `metadata.reference`.

### v0.54.0, PayPal (2026-12-29)

Built from developer.paypal.com, **not tried against PayPal**: there is no sandbox app yet.

- The core changed in one place: a provider is told the gateway's test mode (`PaymentGateway::providerSettings()`); the forms never store it.
- Holds count as three days, PayPal's guarantee, not the 29 an authorization lives.
- `complete()` asks for the order again after a capture, not trusting the call's answer to hold the payments; `ORDER_ALREADY_CAPTURED` reads as done.
- A capture `PARTIALLY_REFUNDED` with no refunds listed leaves an asked refund open.

To confirm with keys: how long an order may be approved; where `GET` lists refunds and captures of an authorization; `custom_id` on captures and refunds; the event names to
tick; whether a Ukrainian business may receive money.

### v0.54.0, Paddle (2026-12-29)

Built from developer.paddle.com, **not tried against Paddle**: there is no sandbox account yet.

- The tax is inside the price (`tax_mode: internal`), not on top as the table above had it: the buyer pays the sum on our page.
- The captured sum is the price asked for; `grand_total` is kept as what the buyer paid. A refunded sum is never more than the price.
- The checkout's languages have no `uk`: none is sent for it.
- A notice that comes before `start()` has stored the transaction takes its id from the event.

To confirm with keys: the shape of `details.line_items` and `items` in the answer; whether a transaction without a customer opens in Checkout; the minimum of each currency.

### v0.54.0, fixes after the final review (2026-12-29)

- Paddle: the checkout is in the buyer's browser, so a discount, another quantity or another item is recorded at what was paid and flagged. A refund of all the buyer paid
  counts as the whole price (a tax may be taken off an inclusive price for a business buyer; to confirm in the sandbox).
- PayPal: a 404 of an attempt with money is "no answer"; a capture that is pending, or an authorization taken whose capture is not listed, leaves the operation open; only
  immediate payment methods; the cached token is encrypted.
- Stripe: cards alone, as a bank debit would outlive the session and could be paid twice; a key of the other mode is refused before any call.
- A notice about an attempt of another gateway is answered 200: one account may serve several.
