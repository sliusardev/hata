<?php

namespace Hata\Http;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A sign-in page's form that is refused: the same page with the message under the email and what was typed, as 429 (a
 * limit) or another status. A redirect back could not carry the status.
 */
final class RefusedForm
{
    /**
     * @param  class-string  $page  Fortify's contract of the page's view
     * @param  string  $message  a translation key
     *
     * @throws ValidationException for a request that wants JSON
     */
    public static function answer(Request $request, string $page, string $message, int $status = 429): Response
    {
        $errors = ['email' => [(string) __($message)]];

        if ($request->expectsJson()) {
            throw ValidationException::withMessages($errors)->status($status);
        }

        $request->session()->now('_old_input', $request->except(['_token', 'password', 'password_confirmation', 'current_password']));
        View::share('errors', (new ViewErrorBag)->put('default', new MessageBag($errors)));

        return Router::toResponse($request, app($page))->setStatusCode($status);
    }
}
