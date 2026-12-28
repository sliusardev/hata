<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Inbox\Submission;
use Hata\Security\GuestLimits;
use Hata\Security\SecurityEventType;
use Hata\Security\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginViewResponse;
use Laravel\Fortify\Contracts\RegisterResponse;
use Laravel\Fortify\Contracts\RegisterViewResponse;
use Laravel\Fortify\Contracts\RequestPasswordResetLinkViewResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Holds back floods on the forms a guest may send (`GuestLimits`), and answers a bot caught in the sign-up form's trap
 * as if it had signed up. On all of Fortify's routes, since Fortify takes one list for them.
 */
class GuardGuestForms
{
    public function __construct(private readonly GuestLimits $limits, private readonly SecurityLog $log) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $form = $request->route()?->getName();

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
            return $this->refuse($request, RegisterViewResponse::class, $refusal);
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
        $refusal = $this->limits->reset($request);

        return $refusal === null ? $next($request) : $this->refuse($request, RequestPasswordResetLinkViewResponse::class, $refusal);
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    private function signIn(Request $request, Closure $next): Response
    {
        if (($refusal = $this->limits->signIn($request)) !== null) {
            return $this->refuse($request, LoginViewResponse::class, $refusal);
        }

        $response = $next($request);

        // Fortify says "wrong email or password" as a validation error
        if (! self::failedValidation($response)) {
            $this->limits->giveBackSignIn($request);
        }

        return $response;
    }

    /**
     * The router turns an exception into a response, and leaves it there.
     */
    private static function failedValidation(Response $response): bool
    {
        return ($response->exception ?? null) instanceof ValidationException;
    }

    /**
     * The same page with the message under the email and what was typed, as 429: a redirect back could not carry the status.
     *
     * @param  class-string  $page
     */
    private function refuse(Request $request, string $page, string $message): Response
    {
        $errors = ['email' => [(string) __($message)]];

        if ($request->expectsJson()) {
            throw ValidationException::withMessages($errors)->status(429);
        }

        $request->session()->now('_old_input', $request->except(['_token', 'password', 'password_confirmation']));
        View::share('errors', (new ViewErrorBag)->put('default', new MessageBag($errors)));

        return Router::toResponse($request, app($page))->setStatusCode(429);
    }
}
