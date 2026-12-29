<?php

namespace Hata\Payments;

use Hata\Actions\Action;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Notifications\Notification;
use Hata\Support\Permissions\UsersWithPermission;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What `hata:payments-check` does: a notice may be lost, so the providers are asked about what should have changed, and
 * the people are told of a hold that ends soon.
 */
final class PaymentsCheck
{
    /**
     * How many payments a run asks about.
     */
    public const int BATCH = 50;

    /**
     * No payment is begun after this long, so that a run is over before its lock is.
     */
    private const int RUN_SECONDS = 240;

    /**
     * A younger attempt, or operation, is left to its notice.
     */
    private const int NOTICE_MINUTES = 2;

    /**
     * What a provider still does not know of a hold, or of an attempt with no end, after this long is left to people.
     */
    private const int GIVE_UP_DAYS = 30;

    public function __construct(private readonly Cashier $cashier) {}

    /**
     * Asks about the payments that are due, the longest unasked first. What is younger than an hour is asked about at
     * every run, the rest once an hour.
     *
     * @return int how many were asked about
     */
    public function ask(): int
    {
        $until = now()->addSeconds(self::RUN_SECONDS);
        $asked = 0;

        $due = $this->due()
            // NULLs come last in PostgreSQL and first in the others
            ->orderByRaw('case when checked_at is null then 0 else 1 end')
            ->orderBy('checked_at')
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();

        foreach ($due as $payment) {
            if (now()->isAfter($until)) {
                break;
            }

            $asked++;

            try {
                $this->cashier->refresh($payment, null);
            } catch (PaymentFailed) {
                // no answer now: its turn comes again
            } catch (Throwable $exception) {
                // never its text, which may quote the query
                Log::warning('A payment could not be checked.', ['payment' => $payment->id, 'exception' => $exception::class]);
            }
        }

        return $asked;
    }

    /**
     * Tells everyone who may see payments, once, of each hold that ends within a day.
     *
     * @return int how many holds
     */
    public function warn(): int
    {
        $ending = Payment::query()
            ->where('state', PaymentState::Held)
            ->whereNull('warned_at')
            ->whereBetween('held_until', [now(), now()->addDay()])
            ->orderBy('held_until')
            ->limit(self::BATCH)
            ->get();
        $users = $ending->isEmpty() ? [] : UsersWithPermission::query('payments.view')->get();
        $warned = 0;

        foreach ($ending as $payment) {
            if (! $this->cashier->claimHoldWarning($payment)) {
                continue;
            }

            $warned++;

            try {
                $this->ring($payment, $users);
            } catch (Throwable $exception) {
                Log::warning('A hold that ends soon could not be put under the bell.', ['payment' => $payment->id, 'exception' => $exception::class]);
            }
        }

        return $warned;
    }

    /**
     * @param  iterable<int, Model&Authenticatable&HataUser>  $users
     */
    private function ring(Payment $payment, iterable $users): void
    {
        $url = Hata::panel('admin')->route('payments.edit', ['record' => $payment->id], absolute: false);

        foreach ($users as $user) {
            $locale = (string) $user->preferredLocale();

            Notification::make()
                ->title((string) __('hata::payments.bell.hold_title', locale: $locale))
                ->body((string) __('hata::payments.bell.hold_body', [
                    'description' => $payment->description,
                    'sum' => Currency::format($payment->amount, $payment->currency, $locale),
                    'date' => (string) $payment->held_until?->copy()->tz((string) config('hata.panel.timezone'))->settings(['locale' => $locale])->isoFormat('LL, LT'),
                ], $locale))
                ->icon('clock')
                ->warning()
                ->actions([Action::make('open')->label((string) __('hata::payments.bell.open', locale: $locale))->url($url)->markAsRead()])
                ->sendToDatabase($user);
        }
    }

    /**
     * @return Builder<Payment>
     */
    private function due(): Builder
    {
        $noticeCame = now()->subMinutes(self::NOTICE_MINUTES);
        $hourAgo = now()->subHour();
        $gaveUp = now()->subDays(self::GIVE_UP_DAYS);

        // an open attempt: until a day after its end, as money may be told of late; a cancelled one until its end, as the
        // buyer may still pay it where the provider did not withdraw it
        $attempts = fn (Builder $query) => $query->select('payment_id')->from((new PaymentAttempt)->getTable())
            ->where('created_at', '<=', $noticeCame)
            ->where('created_at', '>=', $gaveUp)
            ->whereNotNull('next_step')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->where('state', AttemptState::Pending)
                    ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()->subDay())))
                ->orWhere(fn (Builder $query) => $query
                    ->where('state', AttemptState::Cancelled)
                    ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()))));

        $hourly = fn (Builder $query) => $query->whereNull('checked_at')->orWhere('checked_at', '<=', $hourAgo);

        return Payment::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query
                ->whereIn('id', PaymentAttempt::query()->tap($attempts))
                ->where(fn (Builder $query) => $hourly($query)->orWhereIn('id', PaymentAttempt::query()->tap($attempts)->where('created_at', '>=', $hourAgo))))
            ->orWhere(fn (Builder $query) => $query
                ->whereNotNull('operation')
                ->where('operation_at', '<=', $noticeCame)
                ->where(fn (Builder $query) => $hourly($query)->orWhere('operation_at', '>=', $hourAgo)))
            ->orWhere(fn (Builder $query) => $query
                ->where('state', PaymentState::Held)
                ->whereBetween('held_until', [$gaveUp, now()])
                ->where(fn (Builder $query) => $hourly($query)->orWhere('held_until', '>=', $hourAgo))));
    }
}
