<?php

namespace Hata\Contracts;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;

/**
 * A service that tells people from robots on the site's open forms: sign-up, "Forgot password", the public forms that ask
 * for it, and any form of a package (a shop's checkout). Hata's own is `Hata\Security\Turnstile`; a site binds another in
 * the container.
 */
interface BotCheck
{
    /**
     * Whether it is set up. When it is not, `widget()` draws nothing and `passes()` lets everybody through.
     */
    public function isActive(): bool;

    /**
     * What goes inside a `<form>` on a page this site draws. `$action` names the form in the service's own reports:
     * Latin letters, digits, `-` and `_`, 32 at most.
     *
     * A form sent without a new page dispatches `hata-bot-check-reset` (bubbling) on itself after an attempt, since an
     * answer is good for one call: a widget whose answers are single-use gives a new one then.
     */
    public function widget(string $action): Htmlable;

    /**
     * The same as plain HTML to copy into a page this site does not draw. Empty when it is not set up.
     */
    public function snippet(string $action): string;

    /**
     * Whether the form may be taken. A service that does not answer lets the person through. An answer is good for one
     * call, so ask once a request, before anything is stored or sent.
     */
    public function passes(Request $request): bool;
}
