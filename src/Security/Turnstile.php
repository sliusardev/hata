<?php

namespace Hata\Security;

use Hata\Channels\OutgoingRequest;
use Hata\Contracts\BotCheck;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;

/**
 * Cloudflare Turnstile: on once both keys are there (`hata.security.turnstile`). When Cloudflare does not answer, or no
 * longer takes the secret, the person is let through with a warning in the log: the limits stay, and a fault that is not
 * the visitor's must not close the site's forms.
 */
final class Turnstile implements BotCheck
{
    /**
     * The field of the visitor's answer. A name that starts with `_` is not stored with a public form's message.
     */
    public const string FIELD = '_bot_check';

    public const string SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js';

    public const string VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private const int CONNECT_SECONDS = 3;

    private const int TIMEOUT_SECONDS = 5;

    /**
     * The errors that are not the visitor's. `bad-request` is not among them: what the visitor sent may cause it.
     */
    private const array FAULTS = ['missing-input-secret', 'invalid-input-secret', 'internal-error'];

    public function isActive(): bool
    {
        return filled(config('hata.security.turnstile.site_key')) && filled(config('hata.security.turnstile.secret'));
    }

    public function widget(string $action): Htmlable
    {
        return new HtmlString($this->isActive() ? view('hata::partials.bot-check', [
            'script' => self::SCRIPT.'?render=explicit',
            'options' => [
                'sitekey' => (string) config('hata.security.turnstile.site_key'),
                'action' => $action,
                'language' => str_replace('_', '-', app()->getLocale()),
                'response-field-name' => self::FIELD,
            ],
        ])->render() : '');
    }

    public function snippet(string $action): string
    {
        return $this->isActive() ? implode("\n", [
            '<div class="cf-turnstile" data-sitekey="'.e((string) config('hata.security.turnstile.site_key')).'" data-action="'.e($action).'" data-response-field-name="'.self::FIELD.'"></div>',
            '<script src="'.self::SCRIPT.'" async defer></script>',
            // Back brings the page with an answer that was used already
            '<script>addEventListener("pageshow", (event) => event.persisted && window.turnstile?.reset())</script>',
        ]) : '';
    }

    public function passes(Request $request): bool
    {
        if (! $this->isActive()) {
            return true;
        }

        return $this->accepts($request->input(self::FIELD)) ?? true;
    }

    /**
     * Whether Cloudflare takes a widget's answer with the keys in effect; null, with a warning in the log, when the fault is
     * not the visitor's.
     */
    public function accepts(mixed $token): ?bool
    {
        // asked without an answer too: while Cloudflare is down its widget gives nobody one
        $errors = $this->ask((string) config('hata.security.turnstile.secret'), is_string($token) && preg_match('/^[\x21-\x7E]{1,2048}$/D', $token) === 1 ? $token : '');
        $fault = $errors === null ? ['no-answer'] : array_values(array_intersect(self::FAULTS, $errors));

        if ($fault !== []) {
            Log::warning('Cloudflare Turnstile could not check an answer.', ['errors' => $fault]);

            return null;
        }

        return $errors === [];
    }

    /**
     * Whether Cloudflare says that there is no such secret key. False when it does not answer.
     */
    public function refusesSecret(string $secret): bool
    {
        return in_array('invalid-input-secret', $this->ask($secret, 'none') ?? [], true);
    }

    /**
     * What is wrong with the answer: nothing (`[]`), the codes of Cloudflare, or null when Cloudflare gave no verdict.
     *
     * @return list<string>|null
     */
    private function ask(string $secret, string $token): ?array
    {
        try {
            $verdict = OutgoingRequest::make()
                ->connectTimeout(self::CONNECT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->asForm()
                ->post(self::VERIFY, ['secret' => $secret, 'response' => $token])
                ->json();
        } catch (ConnectionException) {
            return null;
        }

        return match (is_array($verdict) ? $verdict['success'] ?? null : null) {
            true => [],
            false => array_values(array_filter((array) ($verdict['error-codes'] ?? []), is_string(...))) ?: ['unknown'],
            default => null,
        };
    }
}
