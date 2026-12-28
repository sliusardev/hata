<?php

namespace Hata\Security;

use Hata\Contracts\HataUser;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The letter with the link that confirms an email (Laravel's `VerifyEmail`, unless the site's user sends its own).
 * Hata listens to a sign-up itself, and Laravel's own listener, which a site may have or not, leaves Hata's users to it
 * (`FortifyServiceProvider`). A mail server that is down must not turn a made account into an error page: the person asks
 * for the letter again on the notice page.
 */
final class ConfirmationLetter
{
    public function handle(Registered $event): void
    {
        if ($event->user instanceof HataUser && ! $event->user->hasVerifiedEmail()) {
            $this->send($event->user);
        }
    }

    /**
     * Whether it was sent.
     */
    public function send(HataUser $user): bool
    {
        try {
            $user->sendEmailVerificationNotification();

            return true;
        } catch (Throwable $exception) {
            // never the exception's own text: it may hold the mail server's address and the person's
            Log::warning('The letter that confirms an email could not be sent.', ['user' => $user->getKey(), 'exception' => $exception::class]);

            return false;
        }
    }
}
