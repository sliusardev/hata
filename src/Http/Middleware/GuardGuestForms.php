<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Contracts\BotCheck;
use Hata\Contracts\HataUser;
use Hata\Http\RefusedForm;
use Hata\Inbox\Submission;
use Hata\Security\ConfirmationLetter;
use Hata\Security\GuestLimits;
use Hata\Security\SecurityEventType;
use Hata\Security\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\EmailVerificationNotificationSentResponse;
use Laravel\Fortify\Contracts\LoginViewResponse;
use Laravel\Fortify\Contracts\RegisterResponse;
use Laravel\Fortify\Contracts\RegisterViewResponse;
use Laravel\Fortify\Contracts\RequestPasswordResetLinkViewResponse;
use Laravel\Fortify\Contracts\VerifyEmailViewResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Holds back floods on the forms a guest may send (`GuestLimits`), and answers a bot caught in the sign-up form's trap
 * as if it had signed up. Whoever does not pass the check for robots (`BotCheck`) is refused. Asking for one more confirmation letter, signed in and not yet confirmed, is held back too. On all of Fortify's routes, since Fortify takes one list for them.
 */
class GuardGuestForms
{
    public function __construct(private readonly GuestLimits $limits, private readonly SecurityLog $log, private readonly BotCheck $botCheck) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $form = $request->route()?->getName();

        if ($form === 'verification.send') {
            return $this->confirmation($request, $next);
        }

        // who is signed in is sent away by `guest`, after this
        if (! in_array($form, ['register.store', 'password.email', 'login.store'], true) || Auth::guard(config('fortify.guard'))->check()) {
            return $next($request);
        }

        return match ($form) {
            'register.store' => $this->signUp($request, $next),
            'password.email' => $this->reset($request, $next),
            'login.store' => $this->signIn($request, $next),
        };
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    private function signUp(Request $request, Closure $next): Response
    {
        // before the limits: bots must not use up the site's ceiling
        if ($request->filled(Submission::TRAP)) {
            $this->log->count(SecurityEventType::Bot, $request->ip());

            return Router::toResponse($request, app(RegisterResponse::class));
        }

        if (($refusal = $this->limits->signUp($request)) !== null) {
            return RefusedForm::answer($request, RegisterViewResponse::class, $refusal);
        }

        // after the limits, which hold back the questions to the service too
        if (! $this->botCheck->passes($request)) {
            $this->limits->giveBackSignUp($request);

            return $this->refuseBot($request, RegisterViewResponse::class);
        }

        $response = $next($request);

        if (self::failedValidation($response)) {
            $this->limits->giveBackSignUp($request);
        }

        return $response;
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    private function reset(Request $request, Closure $next): Response
    {
        if (($refusal = $this->limits->reset($request)) !== null) {
            return RefusedForm::answer($request, RequestPasswordResetLinkViewResponse::class, $refusal);
        }

        if (! $this->botCheck->passes($request)) {
            $this->limits->giveBackReset();

            return $this->refuseBot($request, RequestPasswordResetLinkViewResponse::class);
        }

        $this->log->count(SecurityEventType::ResetRequest, $request->ip());

        return $next($request);
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    private function confirmation(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof HataUser || $user->hasConfirmedEmail()) {
            return $next($request);
        }

        if (($refusal = $this->limits->confirmation($request, $user)) !== null) {
            return RefusedForm::answer($request, VerifyEmailViewResponse::class, $refusal);
        }

        // not Fortify's own action: with a dead mail server it is an error page
        if (! app(ConfirmationLetter::class)->send($user)) {
            throw ValidationException::withMessages(['email' => __('hata::auth.verify_email.not_sent')])->status(503);
        }

        return Router::toResponse($request, app(EmailVerificationNotificationSentResponse::class));
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    private function signIn(Request $request, Closure $next): Response
    {
        if (($refusal = $this->limits->signIn($request)) !== null) {
            return RefusedForm::answer($request, LoginViewResponse::class, $refusal);
        }

        $response = $next($request);

        // Fortify says "wrong email or password" as a validation error
        if (! self::failedValidation($response)) {
            $this->limits->giveBackSignIn($request);
        }

        return $response;
    }

    /**
     * @param  class-string  $page
     */
    private function refuseBot(Request $request, string $page): Response
    {
        $this->log->count(SecurityEventType::BotCheck, $request->ip());

        return RefusedForm::answer($request, $page, 'hata::security.refused.bot_check', 422);
    }

    /**
     * The router turns an exception into a response, and leaves it there.
     */
    private static function failedValidation(Response $response): bool
    {
        return ($response->exception ?? null) instanceof ValidationException;
    }
}
