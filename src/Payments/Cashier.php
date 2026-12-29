<?php

namespace Hata\Payments;

use Carbon\CarbonInterface;
use Closure;
use Hata\Contracts\HataUser;
use Hata\Events\PaymentChanged;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * The one place that makes and changes payments, for a module, the public pages, the providers' notices and the admin
 * alike. It checks no permission. A refusal is a `PaymentFailed`.
 *
 * What it keeps, whatever order things come in and however often:
 * - a payment is changed only while its row is locked, and a provider is never called inside that transaction;
 * - states go forward only (`AttemptState::canBecome()`), but money taken or held is always recorded, and flagged where
 *   it does not fit (`PaymentFlag`);
 * - a capture, a release or a refund is written down before the provider is asked (`Payment::$operation`), and no other
 *   is begun until a notice or `refresh()` says what came of it.
 */
final class Cashier
{
    /**
     * How long a provider may not know yet of an operation it did not confirm; after that its word that nothing was done
     * is believed.
     */
    public const int SETTLE_MINUTES = 10;

    private const int START_LOCK_SECONDS = 60;

    /**
     * How many attempts without money `refresh()` asks about in one payment: each is a call.
     */
    private const int ASK_ATTEMPTS = 5;

    private const int DESCRIPTION_MAX = 255;

    private const int CODE_MAX = 100;

    /**
     * @param  int  $startWait  how many seconds a second press of "Pay" waits for the first
     */
    public function __construct(private readonly PaymentProviders $providers, private readonly int $startWait = 12) {}

    /**
     * The payment of what is owed for a record: its sum less what is already paid or held for it, through any gateway
     * (`Payment::coveredAmount()`). The open one of this record, gateway and mode is given again, at that sum: attempts
     * opened at another are cancelled. Else a new one is made. A payment keeps its currency, so for another one it is
     * cancelled and made anew.
     *
     * When nothing is left to pay, the payment that has the money is given, whatever the gateway and the mode: its page
     * says that it is held or paid, and `start()` refuses it. So is one whose money a person must look at first.
     *
     * May be called inside a transaction; the provider is told of cancelled attempts after it.
     *
     * @throws PaymentFailed
     */
    public function request(Model&Payable $record, PaymentGateway $gateway, PaymentMode $mode): Payment
    {
        return DB::transaction(function () use ($record, $gateway, $mode): Payment {
            $this->beginWriting();
            // two requests at once for one record: the second waits here, then finds the payment of the first
            $record->newQueryWithoutScopes()->whereKey($record->getKey())->lockForUpdate()->first([$record->getKeyName()]);

            $currency = strtoupper($record->paymentCurrency());
            $payments = $this->paymentsOf($record);
            $counted = $payments->filter(fn (Payment $payment): bool => $payment->currency === $currency && $payment->countsAsMoney());
            $covered = (int) $counted->sum(fn (Payment $payment): int => $payment->coveredAmount());
            $sum = $record->paymentAmount() - $covered;

            // money in another currency has no sum here: until it is settled, or the payment cancelled, no more is asked for
            $settled = $counted->first(fn (Payment $payment): bool => $payment->state === PaymentState::Pending && $payment->flag !== null && $payment->coveredAmount() === 0)
                ?? ($covered > 0 && $sum <= 0 ? $counted->first(fn (Payment $payment): bool => $payment->coveredAmount() > 0) : null);

            if ($settled !== null) {
                return $settled;
            }

            $locale = $record->paymentLocale();
            $description = $this->describe($record->paymentDescription($locale));
            $this->guard($gateway, $sum, $currency, $mode);

            foreach ($payments as $payment) {
                if ($payment->gateway_id !== $gateway->id || $payment->mode !== $mode || ! $payment->isOpen()) {
                    continue;
                }

                if ($payment->currency !== $currency) {
                    $this->close($payment, null);

                    continue;
                }

                if ($payment->amount !== $sum) {
                    $this->write($payment, PaymentEventType::AmountChanged, $sum);
                    $this->cancelAttempts($payment);
                }

                $payment->fill(['amount' => $sum, 'locale' => $locale, 'description' => $description])->save();

                return $payment;
            }

            return $this->make($gateway, $mode, $sum, $currency, $description, $locale, null, [
                'subject_type' => $record->getMorphClass(),
                'subject_id' => $record->getKey(),
            ]);
        }, 3);
    }

    /**
     * A payment made by hand, with no record behind it. For a receipt it is one line, its description.
     *
     * @throws PaymentFailed
     */
    public function create(PaymentGateway $gateway, int $amount, string $currency, string $description, PaymentMode $mode, string $locale, ?HataUser $user): Payment
    {
        $currency = strtoupper($currency);
        $description = $this->describe($description);
        $this->guard($gateway, $amount, $currency, $mode);

        return DB::transaction(fn (): Payment => $this->make($gateway, $mode, $amount, $currency, $description, $locale, $user), 3);
    }

    /**
     * Where the buyer goes to pay: the step of a live attempt, or of a new one. Two presses at once give one attempt,
     * where the servers share a cache.
     *
     * @throws PaymentFailed when nothing can be paid here now, or the provider would not open it
     */
    public function start(Payment $payment): NextStep
    {
        if (Hata::features()->inactive('payments')) {
            throw PaymentFailed::because('off');
        }

        $this->mayCallProviders();

        try {
            return Cache::lock('hata:payments-start:'.$payment->id, self::START_LOCK_SECONDS)
                ->block($this->startWait, fn (): NextStep => $this->open($payment->id));
        } catch (LockTimeoutException) {
            throw PaymentFailed::because('starting');
        }
    }

    /**
     * Records what a provider says in a notice that was proven to be its own. A repeated or late one changes nothing.
     *
     * @throws PaymentFailed when the gateway has no such attempt; nothing is written then
     */
    public function apply(PaymentGateway $gateway, Notice $notice): void
    {
        $attempt = $notice->reference === null && $notice->externalId === null ? null : PaymentAttempt::query()
            ->when(
                $notice->reference !== null,
                fn (Builder $query) => $query->where('reference', $notice->reference),
                fn (Builder $query) => $query->where('external_id', $notice->externalId),
            )
            ->whereHas('payment', fn (Builder $query) => $query->where('gateway_id', $gateway->id))
            ->latest('id')
            ->first();

        if ($attempt === null) {
            throw PaymentFailed::because('unknown_attempt');
        }

        $this->record($attempt, $notice);
    }

    /**
     * Asks the provider where the attempts stand that may still change, and records it. The payment as it is then.
     *
     * @throws PaymentFailed when the provider did not answer for one of them; what it said of the others is recorded
     */
    public function refresh(Payment $payment, ?HataUser $user): Payment
    {
        $this->mayCallProviders();
        // first, so one that cannot be asked does not keep the others waiting (`PaymentsCheck`)
        Payment::query()->whereKey($payment->id)->toBase()->update(['checked_at' => now()]);
        [$provider, $settings] = $this->connect($payment);

        if ($user !== null) {
            $this->write($payment, PaymentEventType::Checked, user: $user);
        }

        // one that was never opened is not known there; what the provider called failed, expired or released is final
        $known = fn (AttemptState ...$states) => $payment->attempts()
            ->whereIn('state', $states)
            ->where(fn (Builder $query) => $query->whereNotNull('external_id')->orWhereNotNull('next_step'))
            ->latest('id');
        // those with money are always asked about: an operation that is not confirmed is of one of them
        $attempts = $known(AttemptState::Pending, AttemptState::Cancelled)->limit(self::ASK_ATTEMPTS)->get()
            ->concat($known(AttemptState::Held, AttemptState::Paid)->get());
        $failure = null;

        foreach ($attempts as $attempt) {
            try {
                $this->ask($provider, $attempt, $settings);
            } catch (Throwable $exception) {
                $failure ??= $this->failureOf($exception, $payment, $provider);
            }
        }

        return $failure === null ? $payment->refresh() : throw $failure;
    }

    /**
     * The buyer came back. With a provider that takes the money only then (`CompletesOnReturn`) the attempt is completed,
     * by one request at a time; with any other the state is asked for. So it is when the payment may not be paid any
     * more (`mayComplete()`): then no money is taken.
     *
     * @throws PaymentFailed when the provider refused or did not answer
     */
    public function complete(Payment $payment, Request $request): Payment
    {
        $this->mayCallProviders();
        [$provider, $settings] = $this->connect($payment);

        if (! $provider instanceof CompletesOnReturn) {
            return $this->refresh($payment, null);
        }

        $attempt = $payment->attempts()->where('state', AttemptState::Pending)->whereNotNull('next_step')->latest('id')->first();

        if ($attempt === null) {
            return $payment->refresh();
        }

        $claimed = DB::transaction(function () use ($attempt): ?bool {
            $locked = $this->lock($attempt->payment_id);
            $attempt = $locked->attempts->findOrFail($attempt->id);

            if ($attempt->state !== AttemptState::Pending || ! $this->mayComplete($locked, $attempt)) {
                return null;
            }

            // one that got no answer is tried again after a while: the provider may never have heard of it
            if ($attempt->returned_at?->isAfter(now()->subMinutes(self::SETTLE_MINUTES))) {
                return false;
            }

            return $attempt->fill(['returned_at' => now()])->save();
        }, 3);

        if ($claimed !== true) {
            return $claimed === null ? $this->refresh($payment, null) : $payment->refresh();
        }

        try {
            $notice = $provider->complete($attempt->refresh(), $request, $settings);
        } catch (Throwable $exception) {
            $failure = $this->failureOf($exception, $payment, $provider);

            if (! $failure->unanswered) {
                PaymentAttempt::query()->whereKey($attempt->id)->update(['returned_at' => null]);
            }

            throw $failure;
        }

        $this->record($attempt, $notice);

        if ($notice->state === AttemptState::Pending && ! $notice->busy) {
            // not approved yet: they may come back again
            PaymentAttempt::query()->whereKey($attempt->id)->update(['returned_at' => null]);
        }

        return $payment->refresh();
    }

    /**
     * Takes the held money, all of it or `$amount`. The payment as it is then: still held, with its `operation`, when the
     * provider took the order and has not said that it is done.
     *
     * @throws PaymentFailed
     */
    public function capture(Payment $payment, ?int $amount, ?HataUser $user): Payment
    {
        [$provider, $settings, $gateway] = $this->connect($payment);

        if (! $provider instanceof HoldsPayments) {
            throw PaymentFailed::because('cannot_hold');
        }

        return $this->operate($payment, PaymentOperation::Capture, $provider, $settings, $user, function (Payment $payment) use ($amount, $provider): array {
            $attempt = $payment->attempts->firstWhere('state', AttemptState::Held);

            if ($payment->state !== PaymentState::Held || $attempt === null) {
                throw PaymentFailed::because('not_held');
            }

            $amount ??= $attempt->amount;

            return match (true) {
                $amount <= 0 => throw PaymentFailed::because('amount'),
                $amount > $attempt->amount => throw PaymentFailed::because('capture_too_much'),
                $amount < $attempt->amount && ! $provider->capturesPart() => throw PaymentFailed::because('cannot_capture_part'),
                default => [$attempt, $amount],
            };
        }, fn (PaymentAttempt $attempt, int $amount) => $provider->capture($attempt, $amount, $this->linesOf($payment, $gateway, $amount), $settings));
    }

    /**
     * Gives the held money back. Of two holds the later one goes.
     *
     * @throws PaymentFailed
     */
    public function release(Payment $payment, ?HataUser $user): Payment
    {
        [$provider, $settings] = $this->connect($payment);

        if (! $provider instanceof HoldsPayments) {
            throw PaymentFailed::because('cannot_hold');
        }

        return $this->operate($payment, PaymentOperation::Release, $provider, $settings, $user, function (Payment $payment): array {
            $attempt = $payment->attempts->last(fn (PaymentAttempt $attempt): bool => $attempt->state === AttemptState::Held)
                ?? throw PaymentFailed::because('not_held');

            return [$attempt, $attempt->amount];
        }, fn (PaymentAttempt $attempt) => $provider->release($attempt, $settings));
    }

    /**
     * Gives taken money back, at most `Payment::refundable()`. It goes to one attempt: the latest that has as much, so of
     * money that came twice the second goes back.
     *
     * @throws PaymentFailed
     */
    public function refund(Payment $payment, int $amount, ?HataUser $user): Payment
    {
        [$provider, $settings, $gateway] = $this->connect($payment);

        if (! $provider instanceof RefundsPayments) {
            throw PaymentFailed::because('cannot_refund');
        }

        return $this->operate($payment, PaymentOperation::Refund, $provider, $settings, $user, function (Payment $payment) use ($amount, $provider): array {
            if ($amount <= 0) {
                throw PaymentFailed::because('amount');
            }

            $attempt = $payment->attempts->last(fn (PaymentAttempt $attempt): bool => $attempt->refundable() >= $amount)
                ?? throw PaymentFailed::because('refund_too_much');

            return $amount === $attempt->captured_amount || $provider->refundsPart()
                ? [$attempt, $amount]
                : throw PaymentFailed::because('cannot_refund_part');
        }, fn (PaymentAttempt $attempt, int $amount) => $provider->refund($attempt, $amount, $this->linesOf($payment, $gateway, $amount), $settings));
    }

    /**
     * Closes a pending payment that has no money in it, and withdraws its open attempts. One cancelled before is left as
     * it is. May be called inside a transaction; the provider is told after it.
     *
     * @throws PaymentFailed
     */
    public function cancel(Payment $payment, ?HataUser $user): Payment
    {
        DB::transaction(function () use ($payment, $user): void {
            $locked = $this->lock($payment->id);

            if ($locked->state === PaymentState::Cancelled) {
                return;
            }

            if ($locked->state !== PaymentState::Pending || $locked->attempts->contains(fn (PaymentAttempt $attempt): bool => $attempt->holdsMoney())) {
                throw PaymentFailed::because('not_pending');
            }

            $this->close($locked, $user);
        }, 3);

        return $payment->refresh();
    }

    /**
     * Whether the people are to be warned now that the hold ends soon: true once for each hold, whoever asks.
     */
    public function claimHoldWarning(Payment $payment): bool
    {
        return Payment::query()->whereKey($payment->id)
            ->where('state', PaymentState::Held)
            ->whereNull('warned_at')
            ->toBase()
            ->update(['warned_at' => now()]) === 1;
    }

    // ---- Making and starting

    /**
     * @throws PaymentFailed when such a payment could not be paid
     */
    private function guard(PaymentGateway $gateway, int $amount, string $currency, PaymentMode $mode): void
    {
        if ($amount <= 0) {
            throw PaymentFailed::because('amount');
        }

        if (! $gateway->is_active) {
            throw PaymentFailed::because('gateway_off');
        }

        $provider = $this->providerOf($gateway);

        if (preg_match('/\A[A-Z]{3}\z/', $currency) !== 1 || ! $provider->supports($currency)) {
            throw PaymentFailed::because('currency', ['currency' => $currency]);
        }

        if ($mode === PaymentMode::Hold && ! $provider instanceof HoldsPayments) {
            throw PaymentFailed::because('cannot_hold');
        }
    }

    /**
     * Whether the money the buyer approved may be taken now, as `start()` would ask: they may have been away for long.
     */
    private function mayComplete(Payment $payment, PaymentAttempt $attempt): bool
    {
        return $payment->isOpen()
            && $attempt->amount === $payment->amount
            && Hata::features()->active('payments')
            && ($payment->subject_type === null || $payment->payable() !== null);
    }

    private function describe(string $description): string
    {
        $description = mb_substr(self::clean(trim($description)), 0, self::DESCRIPTION_MAX);

        return $description === '' ? throw PaymentFailed::because('description') : $description;
    }

    /**
     * @param  array<string, mixed>  $subject
     */
    private function make(PaymentGateway $gateway, PaymentMode $mode, int $amount, string $currency, string $description, string $locale, ?HataUser $user, array $subject = []): Payment
    {
        $payment = Payment::query()->create([
            ...$subject,
            'token' => Str::random(26),
            'gateway_id' => $gateway->id,
            'mode' => $mode,
            'amount' => $amount,
            'currency' => $currency,
            'description' => $description,
            'locale' => $locale,
            'test' => $gateway->test_mode,
        ]);
        $this->write($payment, PaymentEventType::Created, $amount, user: $user);

        return $payment;
    }

    /**
     * `start()`, while no other request starts this payment.
     */
    private function open(int $paymentId): NextStep
    {
        [$payment, $attempt, $step] = DB::transaction(fn (): array => $this->attemptFor($paymentId), 3);

        if ($step !== null) {
            return $step;
        }

        [$provider, $settings, $gateway] = $this->connect($payment);
        $record = $payment->payable();

        try {
            $step = $provider->start(new AttemptRequest(
                reference: $attempt->reference,
                amount: $attempt->amount,
                currency: $payment->currency,
                mode: $payment->mode,
                description: $payment->description,
                lines: $this->linesOf($payment, $gateway, $attempt->amount),
                locale: $payment->locale,
                email: $record?->paymentEmail(),
                phone: $record?->paymentPhone(),
                returnUrl: PaymentAddresses::return($payment),
                notifyUrl: PaymentAddresses::notify($gateway),
            ), $settings);
        } catch (Throwable $exception) {
            $failure = $this->failureOf($exception, $payment, $provider);
            // the buyer was given nothing to pay at, so it is over either way
            $this->record($attempt, new Notice($attempt->reference, null, AttemptState::Failed, code: $failure->providerCode));

            throw $failure;
        }

        $attempt = DB::transaction(function () use ($payment, $attempt, $step): PaymentAttempt {
            $attempt = $this->lock($payment->id)->attempts->findOrFail($attempt->id);
            // a notice may have come first: what it said stays
            $known = $attempt->readData();
            $attempt->external_id ??= $step->externalId;

            if ($step->data !== [] || $known !== []) {
                $attempt->data = [...$step->data, ...$known];
            }

            $attempt->fill(['next_step' => $step->toArray(), 'expires_at' => self::moment($step->expiresAt)])->save();

            return $attempt;
        }, 3);

        if (in_array($attempt->state, [AttemptState::Cancelled, AttemptState::Failed, AttemptState::Expired], true)) {
            // the payment was cancelled or its sum changed meanwhile
            $this->withdraw($attempt);

            throw PaymentFailed::because('changed');
        }

        return $step;
    }

    /**
     * The payment and the attempt to pay it with: a live one with its step, or a new one the provider is yet to open.
     *
     * @return array{Payment, PaymentAttempt, NextStep|null}
     */
    private function attemptFor(int $paymentId): array
    {
        $payment = $this->lock($paymentId);

        if (! $payment->isOpen()) {
            throw PaymentFailed::because('closed');
        }

        $gateway = $payment->gateway()->firstOrFail();
        $this->guard($gateway, $payment->amount, $payment->currency, $payment->mode);
        $this->settingsOf($gateway);

        if ($payment->subject_type !== null && $payment->payable() === null) {
            throw PaymentFailed::because('record_gone');
        }

        if ($payment->test !== $gateway->test_mode) {
            // opened with the other keys
            $this->cancelAttempts($payment);
            $payment->fill(['test' => $gateway->test_mode])->save();
        }

        foreach ($payment->attempts->where('state', AttemptState::Pending)->reverse() as $attempt) {
            $step = $attempt->nextStep();

            if ($step !== null && $attempt->amount === $payment->amount && $attempt->isLive() && $step->isReusable()) {
                return [$payment, $attempt, $step];
            }

            if ($attempt->isUnopened()) {
                // the process that opened it is gone: this one alone starts the payment now
                $attempt->fill(['state' => AttemptState::Failed])->save();
                $this->write($payment, PaymentEventType::Failed);
            }
        }

        $attempt = $payment->attempts()->create([
            'reference' => strtolower((string) Str::ulid()),
            'amount' => $payment->amount,
            'test' => $gateway->test_mode,
        ]);
        $this->write($payment, PaymentEventType::Started, $payment->amount);

        return [$payment, $attempt, null];
    }

    // ---- Recording

    /**
     * Asks the provider of one attempt and records the answer.
     *
     * @param  array<string, mixed>  $settings
     */
    private function ask(PaymentProvider $provider, PaymentAttempt $attempt, array $settings): void
    {
        $notice = $provider->status($attempt, $settings);

        if ($notice->reference !== null && $notice->reference !== $attempt->reference) {
            throw new LogicException('The payment provider answered about another attempt.');
        }

        $this->record($attempt, $notice, asked: true);
    }

    /**
     * Writes what a provider says of an attempt to it and to its payment, and tells of the change once it is committed.
     * `$asked`: it is the present state, not a message that may have been overtaken.
     */
    private function record(PaymentAttempt $told, Notice $notice, bool $asked = false): void
    {
        DB::transaction(function () use ($told, $notice, $asked): void {
            $payment = $this->lock($told->payment_id);
            $attempt = $payment->attempts->findOrFail($told->id);
            $at = self::moment($notice->at);
            $moves = $attempt->state->canBecome($notice->state);
            $brings = $moves && in_array($notice->state, [AttemptState::Held, AttemptState::Paid], true);

            // an old message is left out, unless it tells of money nobody knew of
            if (! $brings && $at !== null && $attempt->provider_updated_at?->isAfter($at)) {
                return;
            }

            $from = $payment->state;
            $before = $payment->only(['state', 'captured_amount', 'refunded_amount', 'flag']);
            $was = $attempt->state;
            $refunded = $attempt->refunded_amount;

            $attempt->external_id ??= $notice->externalId !== null && mb_strlen($notice->externalId) <= NextStep::EXTERNAL_ID_MAX ? $notice->externalId : null;
            $attempt->charged_amount = $notice->charged ?? $attempt->charged_amount;
            $attempt->provider_updated_at = $at !== null && ! $attempt->provider_updated_at?->isAfter($at) ? $at : $attempt->provider_updated_at;

            if ($notice->data !== []) {
                $attempt->mergeData($notice->data);
            }

            if ($moves) {
                $attempt->state = $notice->state;
            }

            $this->countMoney($payment, $attempt, $notice, $moves);
            $attempt->save();

            if ($moves) {
                $this->move($payment, $attempt, $was, $notice, $at ?? now());
            }

            $returned = $attempt->refunded_amount - $refunded;

            if ($returned > 0) {
                $this->write($payment, PaymentEventType::Refunded, $returned, $notice->code);
            }

            if ($returned > 0 || ($moves && $attempt->state === AttemptState::Released)) {
                $this->liftFlag($payment);
            }

            $expected = $payment->operation === PaymentOperation::Refund && $payment->operation_attempt_id === $attempt->id ? (int) $payment->operation_amount : 0;

            // done in the provider's cabinet, or a chargeback; of money already in question it is what was waited for
            if ($returned > $expected && $payment->state === PaymentState::Paid && in_array($before['flag'], [null, PaymentFlag::Unasked], true)) {
                $this->flag($payment, PaymentFlag::Unasked);
            }

            $this->settle($payment, $attempt, $returned, $asked && ! $notice->busy);

            $payment->captured_amount = (int) $payment->attempts->sum('captured_amount');
            $payment->refunded_amount = (int) $payment->attempts->sum('refunded_amount');
            $payment->save();

            if ($payment->only(array_keys($before)) !== $before) {
                $this->tell($payment, $from);
            }
        }, 3);
    }

    /**
     * The sums of the attempt. They only grow, as the provider's totals do. Money in another currency is not counted: the
     * history alone has it.
     */
    private function countMoney(Payment $payment, PaymentAttempt $attempt, Notice $notice, bool $moves): void
    {
        if ($attempt->state !== AttemptState::Paid || ($notice->currency !== null && strtoupper($notice->currency) !== $payment->currency)) {
            return;
        }

        $captured = $notice->captured;

        if ($captured === null && $moves) {
            // the provider does not say how much: what it was asked for
            $captured = $payment->operation === PaymentOperation::Capture && $payment->operation_attempt_id === $attempt->id
                ? $payment->operation_amount
                : $notice->amount ?? $attempt->amount;
        }

        $more = max($attempt->captured_amount, $captured ?? 0) - $attempt->captured_amount;
        $attempt->captured_amount += $more;
        $attempt->refunded_amount = max($attempt->refunded_amount, $notice->refunded ?? 0);

        if ($more > 0 && ! $moves) {
            $this->write($payment, PaymentEventType::Paid, $more, $notice->code);
        }
    }

    /**
     * The attempt has a new state: the history, the payment's state and its flag follow.
     */
    private function move(Payment $payment, PaymentAttempt $attempt, AttemptState $was, Notice $notice, CarbonInterface $at): void
    {
        $foreign = $notice->currency !== null && strtoupper($notice->currency) !== $payment->currency;
        $this->write(
            $payment,
            PaymentEventType::of($attempt->state),
            match (true) {
                $foreign => $notice->amount,
                $attempt->state === AttemptState::Paid => $attempt->captured_amount,
                $attempt->state === AttemptState::Held, $attempt->state === AttemptState::Released => $notice->amount ?? $attempt->amount,
                default => null,
            },
            $foreign ? strtoupper((string) $notice->currency) : $notice->code,
        );

        $others = $payment->attempts->contains(fn (PaymentAttempt $other): bool => $other->id !== $attempt->id && $other->holdsMoney());

        if ($attempt->state === AttemptState::Released) {
            if (! $others && ($payment->state === PaymentState::Held || ($payment->state === PaymentState::Pending && $was === AttemptState::Pending))) {
                $payment->fill(['state' => PaymentState::Released, 'held_until' => null]);
            }

            return;
        }

        if ($attempt->state !== AttemptState::Held && $attempt->state !== AttemptState::Paid) {
            return;
        }

        if (! $others) {
            // a test is a test by the keys it was paid with
            $payment->test = $attempt->test;
        }

        $fits = $this->fits($payment, $attempt, $was, $notice);

        if (! $fits) {
            $this->flag($payment, PaymentFlag::Mismatch);
        } elseif ($others) {
            $this->flag($payment, PaymentFlag::Twice);
        } elseif ($payment->state === PaymentState::Cancelled || $payment->state === PaymentState::Released) {
            $this->flag($payment, PaymentFlag::Late);
        }

        if (! $fits) {
            return;
        }

        if ($attempt->state === AttemptState::Paid) {
            $payment->paid_at ??= $at;
            $payment->fill(['state' => PaymentState::Paid, 'held_until' => null]);
        } elseif ($payment->state !== PaymentState::Paid && $payment->state !== PaymentState::Held) {
            $provider = $this->providers->provider($payment->gateway->type);
            $payment->fill([
                'state' => PaymentState::Held,
                'held_until' => $provider instanceof HoldsPayments ? $at->copy()->addDays($provider->holdDays()) : null,
                'warned_at' => null,
            ]);
        }
    }

    /**
     * Whether the money is what was asked for in this attempt, and what is owed now. A held sum was checked when it was
     * held, so a capture need not name it again.
     */
    private function fits(Payment $payment, PaymentAttempt $attempt, AttemptState $was, Notice $notice): bool
    {
        $wasHeld = $was === AttemptState::Held;

        return ($notice->amount === $attempt->amount || ($wasHeld && $notice->amount === null))
            && (($notice->currency !== null && strtoupper($notice->currency) === $payment->currency) || ($wasHeld && $notice->currency === null))
            && $attempt->amount === $payment->amount
            && ($attempt->state === AttemptState::Held || match ($payment->mode) {
                PaymentMode::Charge => $attempt->captured_amount === $attempt->amount,
                PaymentMode::Hold => $attempt->captured_amount > 0 && $attempt->captured_amount <= $attempt->amount,
            });
    }

    private function flag(Payment $payment, PaymentFlag $flag): void
    {
        $payment->flag ??= $flag;
        $this->write($payment, PaymentEventType::Flagged, code: $flag->value);
    }

    /**
     * Money went back: the flag goes when nothing is left of what it was about.
     */
    private function liftFlag(Payment $payment): void
    {
        $kept = $payment->attempts->filter(fn (PaymentAttempt $attempt): bool => $attempt->holdsMoney())->count();

        if ($payment->flag !== null && $kept <= ($payment->flag === PaymentFlag::Twice ? 1 : 0)) {
            $payment->flag = null;
        }
    }

    /**
     * Ends the operation the provider was asked for, once its sum or state shows it done, or (`$sure`: the provider was
     * asked, and works on nothing) once it had its time and nothing was done.
     */
    private function settle(Payment $payment, PaymentAttempt $attempt, int $returned, bool $sure): void
    {
        if ($payment->operation === null || $payment->operation_attempt_id !== $attempt->id) {
            return;
        }

        $done = $payment->operation === PaymentOperation::Refund
            ? $returned >= (int) $payment->operation_amount
            : $attempt->state !== AttemptState::Held;

        if (! $done && ! ($sure && $payment->operation_at?->isBefore(now()->subMinutes(self::SETTLE_MINUTES)))) {
            return;
        }

        if (! $done) {
            $this->write($payment, PaymentEventType::refused($payment->operation), $payment->operation_amount);
        }

        $this->endOperation($payment);
    }

    private function endOperation(Payment $payment): void
    {
        $payment->fill(['operation' => null, 'operation_amount' => null, 'operation_attempt_id' => null, 'operation_at' => null]);
    }

    private function tell(Payment $payment, PaymentState $from): void
    {
        DB::afterCommit(function () use ($payment, $from): void {
            rescue(fn () => PaymentChanged::dispatch($payment->fresh() ?? $payment, $from));
        });
    }

    // ---- Moving held and taken money

    /**
     * Writes the operation down, asks the provider for it, and reads what came of it.
     *
     * @param  array<string, mixed>  $settings
     * @param  Closure(Payment): array{PaymentAttempt, int}  $choose  the attempt and the sum, or a refusal; the payment is locked
     * @param  Closure(PaymentAttempt, int): void  $call
     */
    private function operate(Payment $payment, PaymentOperation $operation, PaymentProvider $provider, array $settings, ?HataUser $user, Closure $choose, Closure $call): Payment
    {
        $this->mayCallProviders();

        [$attempt, $amount] = DB::transaction(function () use ($payment, $operation, $user, $choose): array {
            $locked = $this->lock($payment->id);

            if ($locked->operation !== null) {
                throw PaymentFailed::because('busy');
            }

            [$attempt, $amount] = $choose($locked);

            try {
                $attempt->readData();
            } catch (DecryptException) {
                throw PaymentFailed::because('attempt_unreadable');
            }

            $locked->fill(['operation' => $operation, 'operation_amount' => $amount, 'operation_attempt_id' => $attempt->id, 'operation_at' => now()])->save();
            $this->write($locked, PaymentEventType::asked($operation), $amount, user: $user);

            return [$attempt, $amount];
        }, 3);

        try {
            $call($attempt, $amount);
        } catch (Throwable $exception) {
            $failure = $this->failureOf($exception, $payment, $provider);

            if (! $failure->unanswered) {
                $this->giveUp($payment, $operation, $attempt, $amount, $failure);
            }

            $payment->refresh();

            throw $failure;
        }

        try {
            $this->ask($provider, $attempt, $settings);
        } catch (Throwable $exception) {
            // the order was taken: a notice or the next check will tell
            $this->failureOf($exception, $payment, $provider);
        }

        return $payment->refresh();
    }

    /**
     * The provider said no: nothing was done.
     */
    private function giveUp(Payment $payment, PaymentOperation $operation, PaymentAttempt $attempt, int $amount, PaymentFailed $failure): void
    {
        DB::transaction(function () use ($payment, $operation, $attempt, $amount, $failure): void {
            $locked = $this->lock($payment->id);
            $this->write($locked, PaymentEventType::refused($operation), $amount, $failure->providerCode);

            if ($locked->operation === $operation && $locked->operation_attempt_id === $attempt->id) {
                $this->endOperation($locked);
                $locked->save();
            }
        }, 3);
    }

    // ---- Cancelling

    /**
     * Cancels a locked payment that has no money in it.
     */
    private function close(Payment $payment, ?HataUser $user): void
    {
        $from = $payment->state;
        $payment->fill(['state' => PaymentState::Cancelled])->save();
        $this->write($payment, PaymentEventType::Cancelled, user: $user);
        $this->cancelAttempts($payment);
        $this->tell($payment, $from);
    }

    /**
     * Cancels the pending attempts of a locked payment, at the provider once the transaction is committed.
     */
    private function cancelAttempts(Payment $payment): void
    {
        foreach ($payment->attempts->where('state', AttemptState::Pending) as $attempt) {
            $attempt->fill(['state' => AttemptState::Cancelled])->save();
            $this->write($payment, PaymentEventType::AttemptCancelled);

            // one the provider is just opening is withdrawn by `open()`
            if (! $attempt->isUnopened()) {
                DB::afterCommit(fn () => $this->withdraw($attempt));
            }
        }
    }

    /**
     * Withdraws a cancelled attempt at the provider, where it can. Never throws: money that still comes is recorded. A
     * refusal most likely means that it is paid, so it is asked at once.
     */
    private function withdraw(PaymentAttempt $attempt): void
    {
        $payment = $attempt->payment()->firstOrFail();

        try {
            [$provider, $settings] = $this->connect($payment);

            if (! $provider instanceof CancelsAttempts) {
                return;
            }

            try {
                $provider->cancel($attempt, $settings);
            } catch (Throwable $exception) {
                $this->failureOf($exception, $payment, $provider);
                $this->ask($provider, $attempt, $settings);
            }
        } catch (Throwable $exception) {
            $this->failureOf($exception, $payment);
        }
    }

    // ---- What they share

    /**
     * All the payments of a record, the newest first, each locked: a notice that is being recorded is waited for.
     *
     * @return Collection<int, Payment>
     */
    private function paymentsOf(Model&Payable $record): Collection
    {
        // MySQL shows a caller's transaction the payments as they were at its start, unless they are read to be locked.
        // Not for a record just made, which nobody else has paid: finding none locks the place of the next one, and two
        // orders placed at once would wait for each other.
        $stale = $this->transactions() > 1 && ! $record->wasRecentlyCreated;

        return Payment::query()
            ->where('subject_type', $record->getMorphClass())
            ->where('subject_id', $record->getKey())
            ->orderByDesc('id')
            ->when($stale, fn (Builder $query) => $query->lockForUpdate())
            ->pluck('id')
            ->map(fn (int $id): Payment => $this->lock($id, fresh: true));
    }

    /**
     * The payment with its attempts, its row held until the transaction ends. `$fresh`: the transaction has read
     * something before, so MySQL would show the attempts as they were then.
     */
    private function lock(int $paymentId, bool $fresh = false): Payment
    {
        $this->beginWriting();
        $payment = Payment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();

        // The payment's lock is enough, but inside a caller's transaction MySQL would show them as they were at its start.
        // Only there are they locked: locking none of them locks the place of the next one, and two payments started at
        // once would wait for each other.
        $attempts = $payment->attempts()->orderBy('id')->when($fresh || $this->transactions() > 1, fn (Builder $query) => $query->lockForUpdate());

        return $payment->setRelation('attempts', $attempts->get());
    }

    /**
     * SQLite has no row locks, and a transaction that reads first fails when another writes meanwhile: one that begins
     * with a write waits for its turn. The statement matches no row.
     */
    private function beginWriting(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::table('payments')->where('id', 0)->update(['amount' => 0]);
        }
    }

    /**
     * What a provider did cannot be rolled back, and an operation written down inside an open transaction is seen by
     * nobody else.
     */
    private function mayCallProviders(): void
    {
        if ($this->transactions() > 0) {
            throw new LogicException('A payment provider cannot be called inside a database transaction: commit it first.');
        }
    }

    /**
     * How many transactions are open, a test's own not counted.
     */
    private function transactions(): int
    {
        return app('db.transactions')->callbackApplicableTransactions()->count();
    }

    /**
     * @return array{PaymentProvider, array<string, mixed>, PaymentGateway}
     *
     * @throws PaymentFailed when the gateway cannot be used
     */
    private function connect(Payment $payment): array
    {
        $gateway = $payment->gateway()->firstOrFail();

        return [$this->providerOf($gateway), $this->settingsOf($gateway), $gateway];
    }

    private function providerOf(PaymentGateway $gateway): PaymentProvider
    {
        return $this->providers->provider($gateway->type) ?? throw PaymentFailed::because('provider_unknown');
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsOf(PaymentGateway $gateway): array
    {
        try {
            return $gateway->providerSettings();
        } catch (DecryptException) {
            throw PaymentFailed::because('settings_unreadable');
        }
    }

    /**
     * The goods for a receipt, where the gateway sends them: the record's when they add up to the sum, else one line.
     *
     * @return list<PaymentLine>
     */
    private function linesOf(Payment $payment, PaymentGateway $gateway, int $amount): array
    {
        if (! $gateway->sendsLines()) {
            return [];
        }

        $lines = $payment->payable()?->paymentLines($payment->locale) ?? [];

        return $lines !== [] && array_sum(array_map(fn (PaymentLine $line): int => $line->total, $lines)) === $amount
            ? $lines
            : [new PaymentLine($payment->description, 1, $amount, $amount)];
    }

    private function write(Payment $payment, PaymentEventType $type, ?int $amount = null, ?string $code = null, ?HataUser $user = null): void
    {
        $payment->events()->create([
            'type' => $type,
            'amount' => $amount,
            'code' => $code === null ? null : mb_substr(self::clean($code), 0, self::CODE_MAX),
            'user_id' => $user?->getKey(),
        ]);
    }

    /**
     * What a provider threw, as a refusal; anything that is none is "no answer". Its own text may hold a key or a card, so
     * only the class is logged.
     */
    private function failureOf(Throwable $exception, Payment $payment, ?PaymentProvider $provider = null): PaymentFailed
    {
        if ($exception instanceof PaymentFailed) {
            return $exception;
        }

        Log::warning('A payment provider failed.', [
            'payment' => $payment->id,
            'provider' => $provider === null ? null : $provider::type(),
            'exception' => $exception::class,
            'at' => $exception->getFile().':'.$exception->getLine(),
        ]);

        return PaymentFailed::unanswered();
    }

    /**
     * A provider's moment in the application's timezone, as the database keeps them.
     */
    private static function moment(?CarbonInterface $at): ?CarbonInterface
    {
        return $at === null ? null : Carbon::instance($at)->setTimezone((string) config('app.timezone'));
    }

    /**
     * Valid UTF-8 without null bytes, which PostgreSQL refuses.
     */
    private static function clean(string $text): string
    {
        return str_replace("\0", '', mb_scrub($text, 'UTF-8'));
    }
}
