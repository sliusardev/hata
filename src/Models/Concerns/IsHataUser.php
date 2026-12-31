<?php

namespace Hata\Models\Concerns;

use Hata\Contracts\HataUser;
use Hata\Enums\SystemRole;
use Hata\Models\SignUp;
use Hata\Security\Impersonation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Passkeys;
use Spatie\Permission\Traits\HasRoles;

/**
 * What Hata needs on the host's `User`: roles and permissions, the search index, the locale preference, passkeys
 * and two-factor authentication. The host keeps its own model (`class User extends Authenticatable implements
 * HataUser { use HasFactory, IsHataUser, Notifiable; }`); the trait adds Hata's fillable, hidden and cast
 * attributes to the host's own and never replaces them.
 *
 * @phpstan-require-extends Authenticatable
 *
 * @phpstan-require-implements HataUser
 */
trait IsHataUser
{
    use HasRoles, HasSearchIndex, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Whether the user signed up themselves with an email to confirm, once asked for: one query a request, and only for
     * a user without a confirmed one.
     */
    private ?bool $asksToConfirmEmail = null;

    /**
     * Hata's attributes on top of the host's: a cast the host declares itself for the same column wins. Runs after
     * Eloquent's own initializers (the model's traits come first), so the host's `#[Fillable]`, `#[Guarded]` and
     * `#[Unguarded]` are already applied.
     */
    /**
     * Who is signed in as this user changes neither how they sign in nor whether the account is there, whatever form of
     * Hata's or a package's asks.
     */
    public static function bootIsHataUser(): void
    {
        static::updating(fn (self $user) => app(Impersonation::class)->protect($user, array_keys($user->getDirty())));
        static::deleting(fn (self $user) => app(Impersonation::class)->protect($user, null));

        Passkeys::passkeyModel()::saving(fn (Model $passkey) => app(Impersonation::class)->refuse());
        Passkeys::passkeyModel()::deleting(fn (Model $passkey) => app(Impersonation::class)->refuse());
    }

    public function initializeIsHataUser(): void
    {
        // Only a host that lists its fillable columns, or guards everything, gets Hata's columns added to that list. A
        // host without a fillable list that guards some columns (`$guarded = ['id']`) or none (`$guarded = []`)
        // already fills every other column: a fillable list would turn that into "only these". The property is read
        // rather than getGuarded(), which answers [] while the model is unguarded statically (seeding).
        if ($this->getFillable() !== [] || $this->guarded === ['*']) {
            $this->mergeFillable(['name', 'email', 'password', 'locale']);
        }

        $this->mergeHidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'search_index']);
        $this->mergeCasts(array_diff_key([
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ], $this->getCasts()));
    }

    /**
     * The user's preferred locale, used for notifications such as password reset emails.
     */
    public function preferredLocale(): ?string
    {
        return $this->locale;
    }

    /**
     * Whether the user may enter: only one who signed up themselves while sign-up asked for it (`SignUp`) has to confirm
     * the email first. Laravel's `verified` middleware asks this.
     */
    public function hasVerifiedEmail(): bool
    {
        return $this->hasConfirmedEmail() || ! ($this->asksToConfirmEmail ??= SignUp::asksToConfirm($this));
    }

    /**
     * Whether the present email is known to be the user's own.
     */
    public function hasConfirmedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    /**
     * Confirms the address this user was read with, and only it: when it was changed meanwhile, the link was not sent to
     * the new one.
     */
    public function markEmailAsVerified(): bool
    {
        $now = $this->freshTimestamp();

        if ($this->newQueryWithoutScopes()->whereKey($this->getKey())->where('email', $this->getRawOriginal('email'))->update(['email_verified_at' => $now]) === 0) {
            return false;
        }

        $this->forceFill(['email_verified_at' => $now])->syncOriginalAttribute('email_verified_at');
        SignUp::confirmed($this);

        return true;
    }

    /**
     * Whether the user has the super-admin role.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole(SystemRole::SuperAdmin->value);
    }

    /**
     * The user's initials (at most two letters), shown in the avatar.
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    protected function searchIndexSource(): string
    {
        return $this->name.' '.$this->email;
    }
}
