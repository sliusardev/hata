---
title: Online payments
description: Take money online for any record of your site, or by a link you send, through monobank, WayForPay, LiqPay, Stripe, PayPal, Paddle or a service of your own.
---

A customer pays on the payment service's own page, and Hata keeps what was paid, held and refunded. No card data passes through
your site. The full reference is [Online payments](/hata/reference/payments/).

## 1. Add a payment gateway

Admin → Payments → Payment gateways → Add gateway. Choose the service, give it a name and enter its keys, then press "Check the
connection". The keys are stored encrypted and never shown again.

| Service | What it needs |
|---|---|
| monobank | the token of internet acquiring from web.monobank.ua; hryvnia only |
| WayForPay | the Merchant login and the secret key from the cabinet; hryvnia only |
| LiqPay | the public and the private key from the business cabinet; UAH, USD, EUR |
| Stripe | the secret key, and the signing secret of the webhook you add there; no holds longer than seven days |
| PayPal | the Client ID and Secret of an app, and the Webhook ID; no hryvnia |
| Paddle | an API key and a client-side token; **digital goods only** |
| Test | nothing: its page has "Pay" and "Refuse" buttons. Not available in production |

monobank is new and has not yet been run against monobank itself: make a test payment and a refund before you take real
money.

To try monobank without money, take a token from api.monobank.ua and switch on the gateway's **test mode**: without it test money
counts as real. On a live site
visitors cannot pay through a gateway in test mode.

To try WayForPay without money, enter its public test merchant, `test_merch_n1`, with the secret key printed in [WayForPay's documents](https://wiki.wayforpay.com/en/view/852472),
and switch the test mode on. An invoice of WayForPay cannot be withdrawn: after "Cancel payment" its page stays open for up to a day, and money that still comes is
recorded and flagged.

LiqPay gives back only the whole sum of a payment from here; a part may be given back in its cabinet, and Hata records it. A refund stays "not confirmed" until LiqPay shows it; if it never does, give the money back in the cabinet. It is new and has not yet been run
against LiqPay itself: make a test payment and a refund with your `sandbox_` keys first.

For Stripe, put the gateway's address for notices into Developers → Webhooks with the events `checkout.session.*`, `charge.refunded`,
`refund.updated`, `refund.failed` and `payment_intent.canceled`, and save the signing secret it shows in the gateway. Without it the site refuses Stripe's notices. A
`sk_test_` key goes with the test mode, and the site refuses a key of the other mode. Buyers pay by card, Apple Pay or Google Pay. Disputes are seen in Stripe's dashboard, not in Hata. It is new and has not yet been run against Stripe itself: make a test
payment and a refund with test keys first.

For PayPal, create an app on developer.paypal.com, add the gateway's address for notices to it with the events `CHECKOUT.ORDER.*`, `PAYMENT.CAPTURE.*` and
`PAYMENT.AUTHORIZATION.*`, and save the Webhook ID in the gateway. With a sandbox app's keys switch the test mode on: the site then calls PayPal's sandbox. The money is
taken when the buyer comes back to your site, so an order you cancelled or changed meanwhile is never charged. It is new and has not yet been run against PayPal
itself: make a test payment and a refund with sandbox keys first, and check that PayPal lets your business receive money.

Paddle sells in its own name (a merchant of record) and takes digital goods only. Add the gateway's address for notices in Developer tools → Notifications with the
`transaction.*` and `adjustment.*` events, save its secret key in the gateway, and in Paddle set the default payment link and have your domain approved. The buyer pays
in Paddle's window on your payment page, exactly the sum they saw: the tax is inside it. Paddle reviews refunds, so one stays "not confirmed" until it approves. With
sandbox keys switch the test mode on. It is new and has not yet been run against Paddle itself: make a test payment and a refund in the sandbox first.

Roles need the new permissions: run `php artisan hata:permissions-sync`, then tick them. "View payments" shows the list, "Create payments, capture,
release and refund money" moves money, and the gateways have permissions of their own.

## 2. Take a payment without any code

Admin → Payments → **Create payment**: the sum, the currency, what it is for. You get a link; send it to the customer. The link does not
expire, and opening it takes no money: the customer presses "Pay".

"Hold first" blocks the sum on the card until you press Capture or Release on the payment. monobank keeps a hold for nine days, WayForPay for twenty, LiqPay and Stripe for seven, PayPal for three, and
the bell warns you a day before it ends.

## 3. A "Pay" button on your own record

Say you have bookings, a model `App\Models\Booking` with a `total` in kopecks.

**The model** says what is owed:

```php
use Hata\Payments\HasPayments;
use Hata\Payments\Payable;
use Hata\Payments\PaymentLine;

class Booking extends Model implements Payable
{
    use HasPayments;

    public function paymentAmount(): int
    {
        return $this->total; // the whole total, whatever was paid, in minor units: 1234.50 is 123450
    }

    public function paymentCurrency(): string
    {
        return 'UAH';
    }

    public function paymentDescription(string $locale): string
    {
        return __('Booking :number', ['number' => $this->id], $locale);
    }

    public function paymentLines(string $locale): array
    {
        // for a fiscal receipt: name, quantity, price, sum
        return [new PaymentLine($this->room, 1, $this->total, $this->total)];
    }

    public function paymentLocale(): string
    {
        return $this->locale;
    }

    public function paymentEmail(): ?string
    {
        return $this->email;
    }

    public function paymentPhone(): ?string
    {
        return $this->phone;
    }

    public function paymentReturnUrl(): ?string
    {
        return route('bookings.show', $this);
    }
}
```

**The route** makes the payment and sends the customer to its page. Asked again, it gives the same payment. What is already
paid or held is taken off the sum, so after the total grows the customer pays only the difference; with nothing left you get the payment that has the money, whose page says so:

```php
use Hata\Models\PaymentGateway;
use Hata\Payments\Cashier;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentMode;

Route::post('/bookings/{booking}/pay', function (Booking $booking, Cashier $cashier) {
    Gate::authorize('pay', $booking);

    $gateway = PaymentGateway::query()->where('is_active', true)->where('test_mode', app()->isLocal())->firstOrFail();

    try {
        $payment = $cashier->request($booking, $gateway, PaymentMode::Charge);
    } catch (PaymentFailed $failure) {
        return back()->withErrors(['payment' => $failure->text()]);
    }

    return redirect(hata_payment_url($payment));
})->name('bookings.pay');
```

**The button:**

```blade
@if ($booking->paidAmount() >= $booking->total)
    <p>Paid, thank you.</p>
@elseif ($booking->coveredAmount() >= $booking->total)
    <p>The money is held on your card until we confirm the booking.</p>
@else
    <form action="{{ route('bookings.pay', $booking) }}" method="post">
        @csrf
        <button>Pay</button>
    </form>
@endif
```

`paidAmount()` is the money received, less refunds. `coveredAmount()` also counts what is held.

**When it is paid**, an event tells you, once for each change:

```php
use Hata\Events\PaymentChanged;
use Hata\Payments\PaymentState;

Event::listen(function (PaymentChanged $event) {
    $booking = $event->payment->payable();

    if ($booking instanceof Booking && $event->payment->state === PaymentState::Paid && $booking->paidAmount() >= $booking->total) {
        $booking->update(['confirmed_at' => $booking->confirmed_at ?? now()]);
    }
});
```

Trust this event and `paidAmount()`, never the customer's return to your page: they may come back without having paid. The event also comes after a refund.

The event is delivered at most once: if the server stops at that very moment, or your listener fails, it does not come again. For anything important make the listener a class
that implements `ShouldQueue`, so that the queue retries it, and now and then (a scheduled command) compare `paidAmount()` with the total of the records that still wait for money.

To hold the money instead, ask with `PaymentMode::Hold`, then `$cashier->capture($payment, null, $user)` or `$cashier->release($payment, $user)`. Call these outside
a database transaction. The gateway must be able to hold; monobank, WayForPay, LiqPay, Stripe and PayPal are.

### The page

The payment's page is drawn in your theme's frame. Change it in `resources/views/vendor/hata/payments/page.blade.php`.

## 4. What the admin shows

A payment's card has its state, every attempt and the history: who captured or refunded, how much and when. **Need attention** lists payments a
person must look at: paid twice, paid after they were cancelled, paid in another sum, or refunded by the service without you asking here
(in its cabinet, or as a chargeback). Such money is always recorded, and never counted as an ordinary payment.

If the service does not answer a refund, the card says that it is being confirmed. Do not refund it in the service's cabinet as well: "Ask the service"
shows what happened.

## 5. Cron

Set up `php artisan schedule:run` every minute. The services tell the site about payments themselves, and the site must be reachable from the
internet over HTTPS for that; when a notice is lost, cron asks.

To stop new payments for a while, switch off "Online payment" in Admin → [Features](/hata/data/features/). Refunds still work.

## 6. A service of your own

```bash
php artisan hata:payment-provider FastPay
```

writes `app/Hata/Payments/FastPayProvider.php` and lists it in `config/hata.php`; the service is then in "Add gateway". Its `schema()` is what the
admin asks for, `start()` opens a payment and says where the customer goes, `status()` says where it stands. What else the service can (notices, holds,
refunds, a check of the keys) are interfaces to implement, and the admin offers a button only for what is there. A package adds one with
`Hata::payments()->add(FastPayProvider::class)`.

A service that takes the money only when the customer comes back implements `CompletesOnReturn`. Its `complete()` must be idempotent: when no answer came it is called
again for the same attempt, so send the service a key made of the attempt's `reference`, or ask it first.

Check it with the test trait `Hata\Testing\PaymentProviderContract`, and fake the service with `Http::fake()`.
