<?php

namespace Hata\Http\Controllers;

use Hata\Contracts\HataUser;
use Illuminate\Auth\Events\Verified;
use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Laravel\Fortify\Http\Controllers\VerifyEmailController;
use Laravel\Fortify\Http\Requests\VerifyEmailRequest;

/**
 * The link of the letter, in the place of Fortify's own, which does nothing for a user who may enter without confirming
 * (`hasVerifiedEmail()`): whose email is not confirmed confirms it, whether they were asked to or not.
 */
class ConfirmEmailController extends VerifyEmailController
{
    public function __invoke(VerifyEmailRequest $request): VerifyEmailResponse
    {
        $user = $request->user();

        if ($user instanceof HataUser && ! $user->hasConfirmedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return app(VerifyEmailResponse::class);
    }
}
