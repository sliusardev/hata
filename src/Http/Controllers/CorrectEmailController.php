<?php

namespace Hata\Http\Controllers;

use Hata\Concerns\PasswordValidationRules;
use Hata\Concerns\ProfileValidationRules;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Http\RefusedForm;
use Hata\Models\SignUp;
use Hata\Security\ConfirmationLetter;
use Hata\Security\GuestLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\VerifyEmailViewResponse;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * The notice page's "another address": a mistyped email is corrected before it was confirmed, and the letter goes to the
 * new one. It asks for the password, as every change of the address does.
 */
class CorrectEmailController
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __invoke(Request $request, GuestLimits $limits, ConfirmationLetter $letter): Response
    {
        /** @var HataUser $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(Fortify::redirects('email-verification'));
        }

        $request->merge(['email' => Str::lower($request->string('email')->value())]);
        /** @var array{email: string} $data */
        $data = $request->validate(['email' => $this->emailRules($user->id), 'current_password' => $this->currentPasswordRules()], [], [
            'email' => (string) __('hata::common.fields.email_address'),
            'current_password' => (string) __('hata::common.fields.current_password'),
        ]);

        if (($refusal = $limits->confirmation($request, $user)) !== null) {
            return RefusedForm::answer($request, VerifyEmailViewResponse::class, $refusal);
        }

        if (! $this->correct($user, $data['email'])) {
            return redirect()->intended(Fortify::redirects('email-verification'));
        }

        $user->refresh();

        return $letter->send($user)
            ? redirect()->route('verification.notice')->with('status', Fortify::VERIFICATION_LINK_SENT)
            : redirect()->route('verification.notice')->withErrors(['email' => __('hata::auth.verify_email.not_sent')]);
    }

    /**
     * Stores the new address; false when the old one was confirmed meanwhile. The row is locked: a link followed
     * at the same moment must not confirm the new address.
     */
    private function correct(HataUser $user, string $email): bool
    {
        return DB::transaction(function () use ($user, $email): bool {
            $locked = Hata::userModel()::query()->whereKey($user->id)->lockForUpdate()->first();

            if ($locked === null || $locked->hasVerifiedEmail()) {
                return false;
            }

            $locked->forceFill(['email' => $email])->save();
            // the days until an unconfirmed account is deleted start anew
            SignUp::query()->where('user_id', $locked->getKey())->update(['updated_at' => now()]);

            return true;
        });
    }
}
