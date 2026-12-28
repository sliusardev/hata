<?php

namespace Hata\Security;

use Hata\Contracts\HataUser;
use Hata\Inbox\MaskedIp;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * How often guests may sign up, ask for a password reset and fail to sign in (`hata.security`; 0 is no limit). Each is
 * counted before it happens, so many at once cannot slip past, and given back when it turns out not to count. What is
 * refused does not count either: a limit raised in the admin works at once. With a cache that is down nothing is counted.
 *
 * @phpstan-type Counter array{key: string, max: int, seconds: int, refusal: SecurityEventType}
 */
final class GuestLimits
{
    private const int HOUR = 3600;

    private const int SIGN_IN_SECONDS = 600;

    /**
     * Letters with a new link that an account may ask for in an hour, a corrected address counted too.
     */
    private const int CONFIRMATIONS = 3;

    /**
     * Sign-up forms a visitor may send in an hour, the ones with a mistake in them too.
     */
    private const int SIGN_UP_TRIES = 30;

    public function __construct(private readonly RateLimiter $limiter, private readonly SecurityLog $log, private readonly AttackNotice $notice) {}

    /**
     * The key of the message when the sign-up is refused.
     */
    public function signUp(Request $request): ?string
    {
        $perVisitor = self::limit('sign_ups_per_visitor');
        $tries = $perVisitor > 0 ? max(self::SIGN_UP_TRIES, $perVisitor) : 0;

        return $this->take($request, [
            self::counter('sign-up-try:'.self::visitor($request), $tries, self::HOUR, SecurityEventType::SignUpLimit),
            ...self::signUps($request),
        ]);
    }

    /**
     * The form had a mistake and made no account: only the try stays counted.
     */
    public function giveBackSignUp(Request $request): void
    {
        $this->giveBack(self::signUps($request));
    }

    /**
     * The key of the message when the request for a reset letter is refused. It counts whether the mailbox is known or
     * not, so a refusal tells nothing about it.
     */
    public function reset(Request $request): ?string
    {
        return $this->take($request, [
            self::counter('reset:'.self::visitor($request), self::limit('resets_per_visitor'), self::HOUR, SecurityEventType::ResetLimit),
            self::counter('reset', self::limit('resets_per_hour'), self::HOUR, SecurityEventType::ResetCeiling),
        ]);
    }

    /**
     * No letter came of it: the site's ceiling is not used up. The visitor's own request stays counted.
     */
    public function giveBackReset(): void
    {
        $this->giveBack([self::counter('reset', self::limit('resets_per_hour'), self::HOUR, SecurityEventType::ResetCeiling)]);
    }

    /**
     * The key of the message when one more letter that confirms the email is refused. For the whole site it shares the
     * ceiling of the reset letters. The letter of the sign-up itself is held by the sign-up's limits.
     */
    public function confirmation(Request $request, HataUser $user): ?string
    {
        return $this->take($request, [
            self::counter('confirm:'.$user->id, self::CONFIRMATIONS, self::HOUR, SecurityEventType::ConfirmLimit),
            self::counter('reset', self::limit('resets_per_hour'), self::HOUR, SecurityEventType::ResetCeiling),
        ]);
    }

    /**
     * The key of the message when the visitor has failed to sign in too often.
     */
    public function signIn(Request $request): ?string
    {
        return $this->take($request, self::signIns($request));
    }

    /**
     * It was no failure.
     */
    public function giveBackSignIn(Request $request): void
    {
        $this->giveBack(self::signIns($request));
    }

    /**
     * The visitor's own limit first, so one that is over it does not use up the ceiling of everyone.
     *
     * @return list<Counter>
     */
    private static function signUps(Request $request): array
    {
        return [
            self::counter('sign-up:'.self::visitor($request), self::limit('sign_ups_per_visitor'), self::HOUR, SecurityEventType::SignUpLimit),
            self::counter('sign-up', self::limit('sign_ups_per_hour'), self::HOUR, SecurityEventType::SignUpCeiling),
        ];
    }

    /**
     * @return list<Counter>
     */
    private static function signIns(Request $request): array
    {
        return [self::counter('sign-in:'.self::visitor($request), self::limit('sign_in_failures'), self::SIGN_IN_SECONDS, SecurityEventType::SignInLimit)];
    }

    /**
     * @return Counter
     */
    private static function counter(string $key, int $max, int $seconds, SecurityEventType $refusal): array
    {
        return ['key' => 'hata-security:'.$key, 'max' => $max, 'seconds' => $seconds, 'refusal' => $refusal];
    }

    private static function limit(string $name): int
    {
        return (int) config('hata.security.'.$name);
    }

    /**
     * The address is only ever a keyed hash in the cache.
     */
    private static function visitor(Request $request): string
    {
        return hash_hmac('sha256', MaskedIp::visitor($request->ip()), (string) config('app.key'));
    }

    /**
     * @param  list<Counter>  $counters
     */
    private function take(Request $request, array $counters): ?string
    {
        $refusal = $this->counting(function () use ($counters): ?SecurityEventType {
            foreach ($counters as $i => $counter) {
                if ($counter['max'] > 0 && $this->limiter->hit($counter['key'], $counter['seconds']) > $counter['max']) {
                    $this->giveBack(array_slice($counters, 0, $i + 1));

                    return $counter['refusal'];
                }
            }

            return null;
        });

        if ($refusal === null) {
            return null;
        }

        $ofSite = in_array($refusal, [SecurityEventType::SignUpCeiling, SecurityEventType::ResetCeiling], true);
        $this->log->count($refusal, $ofSite ? null : $request->ip());

        if ($ofSite) {
            $this->notice->send($refusal);
        }

        return 'hata::security.refused.'.$refusal->value;
    }

    /**
     * By the store's own `decrement()`: the limiter's adds a number below zero, which not every store takes. Nothing when the
     * time has ended meanwhile, or the next one would begin with a gift.
     *
     * @param  list<Counter>  $counters
     */
    private function giveBack(array $counters): void
    {
        $this->counting(function () use ($counters): null {
            foreach ($counters as $counter) {
                if ($counter['max'] > 0 && $this->limiter->attempts($counter['key']) > 0) {
                    Cache::store(config('cache.limiter'))->decrement($this->limiter->cleanRateLimiterKey($counter['key']));
                }
            }

            return null;
        });
    }

    /**
     * @param  callable(): ?SecurityEventType  $count
     */
    private function counting(callable $count): ?SecurityEventType
    {
        try {
            return $count();
        } catch (Throwable $exception) {
            // never the exception's own text: it may hold the store's address and password
            Log::warning('The limits of the sign-in pages could not be counted.', ['exception' => $exception::class]);

            return null;
        }
    }
}
