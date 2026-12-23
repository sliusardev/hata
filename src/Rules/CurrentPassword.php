<?php

namespace Hata\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The signed-in user's current password, asked before a change of the account: Laravel's `current_password` with a
 * limit of wrong answers per user, shared by every form that asks, so whoever holds an open session cannot guess it.
 */
class CurrentPassword implements ValidationRule
{
    /**
     * Wrong answers a user may give in a minute.
     */
    public const int ATTEMPTS = 5;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $user = Auth::user();
        $key = 'hata:current-password:'.$user?->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
            $fail('hata::settings.security.too_many_attempts')->translate(['seconds' => RateLimiter::availableIn($key)]);

            return;
        }

        if ($user === null || ! is_string($value) || ! Hash::check($value, $user->getAuthPassword())) {
            RateLimiter::hit($key);
            $fail('validation.current_password')->translate();

            return;
        }

        RateLimiter::clear($key);
    }
}
