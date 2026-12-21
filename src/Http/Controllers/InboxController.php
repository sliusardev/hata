<?php

namespace Hata\Http\Controllers;

use Hata\Inbox\ReceiveMessage;
use Hata\Inbox\SubmissionRefused;
use Hata\Models\InboxForm;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Seo\PageMeta;
use Hata\Themes\ThemeViews;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * The address of a public form (docs/specs/inbox.md). Outside the `web` group: no session, no cookies, no CSRF token,
 * since the form may stand on another site.
 */
class InboxController extends Controller
{
    public function __construct(private readonly ContentLocales $locales) {}

    /**
     * A person is sent on to a page (303, so a reload sends nothing twice), a script gets JSON. A caught bot gets
     * exactly what a person gets.
     */
    public function store(Request $request, ReceiveMessage $receive, string $code): Response
    {
        $form = InboxForm::findByCode($code);

        if ($form === null) {
            return $this->refuse($request, new SubmissionRefused(404, 'not_found'));
        }

        try {
            $message = $receive->handle($form, $request);

            $response = self::answersScript($request)
                ? response()->json(['ok' => true, 'number' => $message->number])
                : redirect()->to($form->redirect_url ?? route('form.thanks', ['code' => $form->code]), 303);
        } catch (SubmissionRefused $refusal) {
            $response = $this->refuse($request, $refusal);
        }

        return $this->withCors($response, $form, $request);
    }

    /**
     * What a browser asks before a script on another site sends JSON.
     */
    public function options(Request $request, string $code): Response
    {
        $form = InboxForm::findByCode($code);

        abort_if($form === null, 404);

        $response = $this->withCors(response()->noContent(), $form, $request);

        if ($response->headers->has('Access-Control-Allow-Origin')) {
            $response->headers->add([
                'Access-Control-Allow-Methods' => 'POST',
                'Access-Control-Allow-Headers' => 'Accept, Content-Type, X-Requested-With',
                'Access-Control-Max-Age' => '3600',
            ]);
        }

        return $response;
    }

    /**
     * The address opened in a browser. A route of its own: the content wildcard takes every GET no route has, and
     * would answer 404.
     */
    public function show(Request $request): Response
    {
        $response = $this->refuse($request, new SubmissionRefused(405, 'method'));
        $response->headers->set('Allow', 'POST, OPTIONS');

        return $response;
    }

    /**
     * The page after a message, drawn by the theme (`forms/thanks`), else by Hata.
     */
    public function thanks(Request $request, PageMeta $meta, ThemeViews $views, string $code): Response
    {
        $form = InboxForm::findByCode($code);

        abort_if($form === null, 404);

        $this->useLanguageOf($request);
        $meta->setTitle(__('hata::inbox.thanks.title'))->setNoindex();

        $response = $views->response($views->formThanks(), 'hata::site.form-thanks', ['form' => $form, 'errors' => new ViewErrorBag]);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    private function refuse(Request $request, SubmissionRefused $refusal): Response
    {
        if (self::answersScript($request)) {
            return response()->json(['ok' => false, 'error' => $refusal->error], $refusal->status);
        }

        $this->useLanguageOf($request);
        // resolved here, not held: scoped to the request
        app(PageMeta::class)->setTitle(__('hata::inbox.refused.title'))->setNoindex();

        return response()->view('hata::site.form-refused', ['error' => $refusal->error, 'errors' => new ViewErrorBag], $refusal->status);
    }

    /**
     * Whether a script waits for the answer: it asks for JSON or sends it, or the browser says that this is no
     * navigation (`fetch` with no `Accept` of its own).
     */
    private static function answersScript(Request $request): bool
    {
        return $request->expectsJson()
            || $request->isJson()
            || ! in_array($request->headers->get('Sec-Fetch-Mode'), [null, '', 'navigate'], true);
    }

    /**
     * Lets a script on an allowed site read the answer, a refusal too.
     */
    private function withCors(Response $response, InboxForm $form, Request $request): Response
    {
        $origin = (string) $request->headers->get('Origin');
        $response->setVary('Origin', false);

        if ($origin !== '' && ReceiveMessage::allowsSource($form, $request)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
        }

        return $response;
    }

    /**
     * The address has no language, so the page speaks that of the page the form is on: its prefix on this site (none is
     * the default language), else the browser's first language the site has, else the default.
     */
    private function useLanguageOf(Request $request): void
    {
        $referer = (string) $request->headers->get('Referer');
        $code = null;

        if (InboxForm::hostOf($referer) === InboxForm::hostOf($request->getHost())) {
            $path = (string) parse_url($referer, PHP_URL_PATH);
            $base = $request->getBaseUrl();
            $path = $base !== '' && str_starts_with($path, $base.'/') ? substr($path, strlen($base)) : $path;
            $code = $this->locales->codeForPrefix(explode('/', trim($path, '/'))[0]);
        } else {
            // Symfony answers with an underscore (`pt_BR`)
            $preferred = $request->getPreferredLanguage($this->locales->activeCodes());
            $code = array_find($this->locales->activeCodes(), fn (string $active): bool => str_replace('-', '_', $active) === $preferred);
        }

        if ($code === null || ! $this->locales->isActive($code)) {
            $code = $this->locales->defaultCode();
        }

        $this->locales->setCurrent($code);
        app()->setLocale($code);
        app('translator')->setFallback($this->locales->interfaceDefault());
    }
}
