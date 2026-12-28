<?php

namespace Hata\Outbox;

use Hata\Channels\ChannelMessage;
use Hata\Channels\Letter;
use Hata\Inbox\Contacts;
use Hata\Models\OutgoingSetting;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/**
 * A message and a record made into what the channels send, the letter rendered: a layout that fails is found here, and
 * the package's goes out instead.
 */
final class Composer
{
    use Localizable;

    /**
     * Where a team message's words are kept in `texts`, beside a customer's languages.
     */
    public const string TEAM = 'team';

    public function __construct(private readonly Outbox $outbox, private readonly Layouts $layouts, private readonly ContentLocales $locales) {}

    /**
     * @param  string|null  $locale  in place of the record's, for a preview
     */
    public function compose(OutgoingMessage $message, OutgoingSetting $setting, Model $record, ?string $locale = null): ChannelMessage
    {
        $locale ??= $this->localeFor($message, $record);

        return $this->withLocale($locale, function () use ($message, $setting, $record, $locale): ChannelMessage {
            $defaults = $message->defaults($locale);
            // a team reads one set of words, whatever the site's language becomes
            $stored = $setting->texts[$message::audience() === Audience::Team ? self::TEAM : $locale] ?? [];
            $values = $message->values($record);
            $words = [];

            foreach ($defaults as $field => $default) {
                $text = trim((string) ($stored[$field] ?? '')) !== '' ? (string) $stored[$field] : $default;
                $words[$field] = $field === 'short' ? Words::fillShort($text, $values) : Words::fill($text, $values);
            }

            $notice = (string) $message->notice($record);
            $subject = trim((string) preg_replace('/\s*\R\s*/u', ' ', "{$notice} {$words['subject']}"));
            $url = $message->url($record);
            $address = (string) $message->replyTo($record);
            $replyTo = Contacts::isEmail($address) ? $address : null;
            $data = [...$message->viewData($record), 'subject' => $subject, 'intro' => $words['intro'], 'outro' => $words['outro'], 'url' => $url];
            [$html, $text, $fellBack] = $this->render($message, $setting->layout ?? $this->outbox->find($message::key())?->defaultLayout, $data);

            return new ChannelMessage(
                title: $subject,
                url: $url,
                replyTo: $replyTo,
                event: $message->event(),
                payload: $message->payload($record),
                short: trim("{$notice} {$words['short']}"),
                letter: new Letter($subject, $html, $text, $replyTo, $fellBack),
            );
        });
    }

    /**
     * A team reads the site's language; a customer's record says its own.
     */
    private function localeFor(OutgoingMessage $message, Model $record): string
    {
        if ($message::audience() === Audience::Team) {
            return $this->locales->interfaceDefault();
        }

        $locale = $message->locale($record);

        return $locale !== null && $this->locales->has($locale) ? $locale : $this->locales->defaultCode();
    }

    /**
     * The chosen layout, or the package's first when it is gone or throws.
     *
     * @param  array<string, mixed>  $data
     * @return array{string, string, bool} HTML, plain text, and whether another layout stands in
     */
    private function render(OutgoingMessage $message, ?string $name, array $data): array
    {
        try {
            $view = $this->layouts->view($message, $name);

            if ($view !== null) {
                return [...$this->both($view, $this->layouts->textView($message, $name), $data), false];
            }

            $failure = [];
        } catch (Throwable $exception) {
            $failure = ['exception' => $exception::class, 'at' => $exception->getFile().':'.$exception->getLine()];
        }

        Log::warning('An email layout cannot be used; the package\'s first goes out instead.', ['message' => $message::key(), 'layout' => $name, ...$failure]);

        $layouts = $message->layouts();
        $first = $layouts[array_key_first($layouts)];

        return [...$this->both($first, view()->exists("{$first}-text") ? "{$first}-text" : null, $data), true];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{string, string}
     */
    private function both(string $view, ?string $textView, array $data): array
    {
        // a view that throws empties its factory's state, a half-drawn page's too: the letter gets a factory of its own
        $factory = clone app('view');
        $factory->share('__env', $factory);
        // a site's file is a path already, a package's view is found by its name
        $render = fn (string $view): string => $factory->file(is_file($view) ? $view : View::getFinder()->find($view), $data)->render();
        $words = implode("\n\n", array_filter([$data['intro'], $data['url'], $data['outro']], filled(...)));

        return [$render($view), $textView === null ? $words : $render($textView)];
    }
}
