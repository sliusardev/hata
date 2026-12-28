<?php

namespace Hata\Inbox;

use Hata\Channels\Deliveries;
use Hata\Contracts\BotCheck;
use Hata\Enums\MessageStatus;
use Hata\Events\FormMessageReceived;
use Hata\Hata;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Takes one submission of a public form: the checks in the order of docs/specs/inbox.md, then the message stored under
 * the form's next number, with a delivery for each channel. A submission that filled in the trap is stored as spam and
 * is no refusal: whoever answers must not tell it apart.
 *
 * @phpstan-import-type Row from Deliveries
 */
final class ReceiveMessage
{
    /**
     * The time a form's `rate_limit` counts over.
     */
    private const int VISITOR_SECONDS = 600;

    private const int PAGE_URL_MAX = 2048;

    private const int USER_AGENT_MAX = 512;

    public function __construct(private readonly RateLimiter $limiter, private readonly Deliveries $deliveries, private readonly MessageBell $bell, private readonly VisitorLanguage $language, private readonly BotCheck $botCheck) {}

    /**
     * @throws SubmissionRefused
     */
    public function handle(InboxForm $form, Request $request): InboxMessage
    {
        if (! $form->is_active || Hata::features()->inactive('forms')) {
            throw new SubmissionRefused(410, 'inactive');
        }

        if (! self::allowsSource($form, $request)) {
            throw new SubmissionRefused(403, 'domain');
        }

        $submission = Submission::fromRequest($request);

        $this->limit($form, $request);

        if (! $submission->trapped && $submission->isEmpty()) {
            throw new SubmissionRefused(422, 'empty');
        }

        if ($submission->trapped) {
            return $this->store($form, $request, $submission, [], null);
        }

        if ($form->bot_check && ! $this->botCheck->passes($request)) {
            throw new SubmissionRefused(422, 'bot_check');
        }

        $subject = $this->subject($submission);

        // the channels are read before the transaction: a channel's own code must not cost the message
        [$message, $delivers] = $this->deliveries->storeWith($form->activeChannels(...), fn (array $rows): array => [
            $this->store($form, $request, $submission, $rows, $subject),
            $rows !== [],
        ]);

        if ($delivers) {
            $this->deliveries->dispatch($message, config('hata.forms.queue'));
        }

        $this->bell->ring($form, $message);
        $this->announce($message);

        return $message;
    }

    /**
     * Whether the page the request comes from may send to the form: the host of `Origin`, else of `Referer`. A page of
     * this site that hides both (`Referrer-Policy: no-referrer`) is known by the browser's `Sec-Fetch-Site`.
     */
    public static function allowsSource(InboxForm $form, Request $request): bool
    {
        if ($request->headers->get('Sec-Fetch-Site') === 'same-origin') {
            return true;
        }

        $origin = (string) $request->headers->get('Origin');
        // a browser that hides the origin says `null`
        $source = $origin === '' || $origin === 'null' ? (string) $request->headers->get('Referer') : $origin;

        return $form->allows(InboxForm::hostOf($source), $request->getHost());
    }

    /**
     * The visitor's own limit first, so one that is over it does not use up the ceiling of everyone. The address is
     * only ever a keyed hash. With a cache that is down the message is taken uncounted.
     */
    private function limit(InboxForm $form, Request $request): void
    {
        $visitor = hash_hmac('sha256', MaskedIp::visitor($request->ip()), (string) config('app.key'));
        $ceiling = (int) config('hata.forms.max_per_minute');

        try {
            $over = $this->limiter->hit("hata-form:{$form->id}:{$visitor}", self::VISITOR_SECONDS) > $form->rate_limit
                || $this->limiter->hit("hata-form:{$form->id}", 60) > $ceiling;
        } catch (Throwable $exception) {
            // never the exception's own text: it may hold the store's address and password
            Log::warning('The limits of a public form could not be counted.', ['form' => $form->id, 'exception' => $exception::class]);
            $over = false;
        }

        if ($over) {
            throw new SubmissionRefused(429, 'rate_limited');
        }
    }

    /**
     * Tells the site's code once the response is sent, so a listener costs the visitor neither time nor the answer.
     */
    private function announce(InboxMessage $message): void
    {
        defer(fn () => rescue(fn () => FormMessageReceived::dispatch($message)), always: true);
    }

    /**
     * The record the form names. Reading it must not cost the message.
     */
    private function subject(Submission $submission): ?Model
    {
        return $submission->record === null ? null : rescue(fn (): ?Model => MessageSubject::read($submission->record));
    }

    /**
     * One transaction: the number is counted up on the form's row, which stays locked to the end, so two submissions at
     * once never get one number on any database.
     *
     * @param  list<Row>  $deliveries
     */
    private function store(InboxForm $form, Request $request, Submission $submission, array $deliveries, ?Model $subject): InboxMessage
    {
        return DB::transaction(function () use ($form, $request, $submission, $deliveries, $subject): InboxMessage {
            // the base query: a message is not a change of the form, so `updated_at` stays
            $row = InboxForm::query()->whereKey($form->id)->toBase();

            // deleted since it was read
            if ($row->increment('last_number') === 0) {
                throw new SubmissionRefused(404, 'not_found');
            }

            $message = InboxMessage::query()->create([
                'form_id' => $form->id,
                'number' => (int) $row->value('last_number'),
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'data' => $submission->data,
                'status' => $submission->trapped ? MessageStatus::Spam : MessageStatus::New,
                'page_url' => $this->pageUrl($request),
                'locale' => $this->language->of($request),
                'user_agent' => $this->header($request, 'User-Agent', self::USER_AGENT_MAX),
                'ip' => MaskedIp::of($request->ip()),
            ]);

            if ($deliveries !== []) {
                $this->deliveries->store($message, $deliveries);
            }

            return $message;
        }, attempts: 3);
    }

    /**
     * The page the form is on, when the browser names one: a web address, nothing else.
     */
    private function pageUrl(Request $request): ?string
    {
        $url = $this->header($request, 'Referer', self::PAGE_URL_MAX);

        return $url !== null && preg_match('#^https?://#i', $url) === 1 ? $url : null;
    }

    private function header(Request $request, string $name, int $max): ?string
    {
        $value = str_replace("\0", '', Submission::utf8((string) $request->headers->get($name)));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
