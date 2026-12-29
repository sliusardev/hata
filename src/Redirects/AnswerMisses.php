<?php

namespace Hata\Redirects;

use Hata\Models\UrlRedirect;
use Hata\Panels\Panels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Sends a visitor of an old address to the new one. Asked when a request is about to be answered 404, wherever that was
 * decided, so a page that opens costs nothing and always wins; a hidden record and a miss are the same 404 and are
 * answered alike. One query, and one after the response when it finds something.
 */
final class AnswerMisses
{
    public function __construct(private readonly Redirects $redirects, private readonly Panels $panels) {}

    /**
     * The redirect for the request, or null to leave the 404. A failure here (no table yet) is reported and leaves it too.
     */
    public function answer(Request $request): ?RedirectResponse
    {
        try {
            $address = $this->mayAnswer($request) ? OldAddress::fromRequest($request) : null;
            $redirect = $address === null ? null : $this->redirects->find($address);

            return $address === null || $redirect === null ? null : self::response($redirect, $address);
        } catch (Throwable $failure) {
            report($failure);

            return null;
        }
    }

    /**
     * Null when the target is the old address again, once its language's prefix is put right: saving refuses such a pair,
     * but the site's prefix may have changed since.
     */
    public static function response(UrlRedirect $redirect, OldAddress $address): ?RedirectResponse
    {
        $target = $redirect->targetFor($address);
        $location = $target->location();

        if (in_array($redirect->source_hash, $target->asOld()?->withLanguagePrefix()->keys() ?? [], true)) {
            return null;
        }

        defer(fn () => rescue(fn () => $redirect->countHit()), always: true);

        // Not kept for good: a mistake can be put right, and a page may open at the old address later.
        return new RedirectResponse($location, $redirect->status, ['Cache-Control' => 'no-cache']);
    }

    /**
     * A read of an address visitors may have: not a panel's, not Livewire's, not a public form's or a payment's, no request for JSON.
     */
    public function mayAnswer(Request $request): bool
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true) || $request->expectsJson()) {
            return false;
        }

        $path = mb_strtolower(trim($request->path(), '/'));
        $taken = [(string) config('hata.forms.path'), (string) config('hata.payments.path')];

        foreach ($this->panels->all() as $panel) {
            $taken[] = $panel->getPath();
        }

        // Livewire's own segment is `livewire-` and eight characters of a hash
        return preg_match('#^livewire(-[0-9a-f]{8})?(/|$)#', $path) !== 1
            && ! array_any($taken, fn (string $prefix): bool => $path === $prefix || str_starts_with($path, $prefix.'/'));
    }
}
