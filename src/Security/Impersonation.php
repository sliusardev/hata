<?php

namespace Hata\Security;

use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Support\Permissions\AccessRules;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Signing in as another user, to see the site as they do (decision 146). The session keeps who did it and as whom, and
 * that counts only while that user is the one signed in.
 */
final class Impersonation
{
    private const string KEY = 'hata.impersonation';

    /**
     * What of the user's account stays theirs alone: whoever changed one of these could keep the account.
     */
    private const array PROTECTED = ['password', 'email', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'];

    public function __construct(private readonly AccessRules $rules, private readonly SecurityLog $log) {}

    public function active(): bool
    {
        return $this->state() !== null;
    }

    /**
     * Never oneself, a super admin, a user stronger than the actor, or a second time on top of the first.
     */
    public function allows(HataUser $actor, HataUser $user): bool
    {
        return ! $this->active()
            && Gate::forUser($actor)->allows('users.impersonate')
            && (string) $actor->getKey() !== (string) $user->getKey()
            && ! $user->isSuperAdmin()
            && $this->rules->userUpdateDenial($actor, $user) === null;
    }

    public function start(HataUser $actor, HataUser $user): void
    {
        abort_unless($this->allows($actor, $user), 403);

        $this->log->add(SecurityEventType::ImpersonationStarted, $actor, ['as' => (string) $user->name]);
        $this->signIn($user);
        session()->put(self::KEY, [$actor->getKey(), $user->getKey()]);
    }

    /**
     * Back to one's own account; signed out instead when that account is gone or may no longer do this.
     */
    public function leave(): void
    {
        $state = $this->state();

        if ($state === null) {
            return;
        }

        $user = Auth::user();
        session()->forget(self::KEY);

        $actor = Hata::userModel()::query()->find($state[0]);

        if ($actor instanceof HataUser) {
            $this->log->add(SecurityEventType::ImpersonationEnded, $actor, ['as' => $user instanceof HataUser ? (string) $user->name : '']);
        }

        if ($actor instanceof HataUser && Gate::forUser($actor)->allows('users.impersonate')) {
            $this->signIn($actor);

            return;
        }

        // not `logout()`: that would cycle the user's "remember me" and sign their own devices out
        Auth::guard('web')->logoutCurrentDevice();
        session()->invalidate();
        session()->regenerateToken();
    }

    /**
     * Refuses a change of the account's security, or its deletion, by who is signed in as that user.
     *
     * @param  list<string>|null  $changed  the changed columns, null when the account is deleted
     */
    public function protect(Authenticatable $user, ?array $changed): void
    {
        $state = $this->state();

        if ($state === null || (string) $state[1] !== (string) $user->getKey()) {
            return;
        }

        abort_if($changed === null || array_intersect($changed, self::PROTECTED) !== [], 403, __('hata::impersonation.blocked'));
    }

    public function refuse(): void
    {
        abort_if($this->active(), 403, __('hata::impersonation.blocked'));
    }

    /**
     * @return array{int|string, int|string}|null who did it and as whom
     */
    private function state(): ?array
    {
        // the session store, not the request's: a console command's or a job's is simply empty
        $state = session()->get(self::KEY);

        return is_array($state) && (string) $state[1] === (string) Auth::guard('web')->id() ? [$state[0], $state[1]] : null;
    }

    private function signIn(HataUser $user): void
    {
        // AuthenticateSession compares the hash with the signed-in user's: it stores the new one itself
        session()->forget('password_hash_web');

        Auth::guard('web')->login($user);
    }
}
