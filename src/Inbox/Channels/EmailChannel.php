<?php

namespace Hata\Inbox\Channels;

use Closure;
use Hata\Forms\Components\Textarea;
use Hata\Hata;
use Hata\Inbox\DeliveryFailed;
use Hata\Models\InboxMessage;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Throwable;

/**
 * A letter to the people who answer the form, through the site's mail settings.
 */
final class EmailChannel implements Channel
{
    private const int MAX_RECIPIENTS = 20;

    /**
     * The admin's page of a message, when it has one.
     */
    private const string MESSAGE_ROUTE = 'form-messages.edit';

    public function __construct(private readonly ContentLocales $locales) {}

    public static function type(): string
    {
        return 'email';
    }

    public function label(): string
    {
        return (string) __('hata::inbox.channels.email.label');
    }

    public function schema(): array
    {
        return [
            Textarea::make('recipients')
                ->label('hata::inbox.channels.email.recipients')
                ->helperText('hata::inbox.channels.email.recipients_hint')
                ->required()
                ->rules([function (string $attribute, mixed $value, Closure $fail): void {
                    $recipients = self::recipients($value);

                    if ($recipients === [] || count($recipients) > self::MAX_RECIPIENTS || ! array_all($recipients, self::isEmail(...))) {
                        $fail(__('hata::inbox.channels.email.recipients_invalid', ['max' => self::MAX_RECIPIENTS]));
                    }
                }])
                ->formatStateUsing(fn (mixed $state): string => implode("\n", self::recipients($state)))
                ->dehydrateStateUsing(fn (mixed $state): array => self::recipients($state)),
        ];
    }

    public function target(array $settings): string
    {
        return implode(', ', self::recipients($settings['recipients'] ?? null));
    }

    public function send(InboxMessage $message, array $settings): Receipt
    {
        $recipients = array_values(array_filter(self::recipients($settings['recipients'] ?? null), self::isEmail(...)));

        if ($recipients === []) {
            throw new DeliveryFailed('hata::inbox.errors.recipients', final: true);
        }

        try {
            // the site's language: the request may be in the visitor's
            Mail::to($recipients)
                ->locale($this->locales->interfaceDefault())
                ->send(new FormMessageMail($message, $this->replyTo($message), $this->adminUrl($message)));
        } catch (TransportExceptionInterface $exception) {
            // its text may quote the letter or the mail settings
            $code = $exception->getCode();

            throw $code > 0
                ? new DeliveryFailed('hata::inbox.errors.mail_refused', $code)
                : new DeliveryFailed('hata::inbox.errors.mail');
        }

        return new Receipt;
    }

    /**
     * The message in the admin, or null when there is no such page. On the site's own address (`app.url`): the request
     * may be the visitor's, who chooses its host.
     */
    public function adminUrl(InboxMessage $message): ?string
    {
        $panel = Hata::panel('admin');

        return $message->exists && Route::has($panel->routeName(self::MESSAGE_ROUTE))
            ? rtrim((string) config('app.url'), '/').$panel->route(self::MESSAGE_ROUTE, ['record' => $message->id], absolute: false)
            : null;
    }

    /**
     * The first valid address among the fields.
     */
    private function replyTo(InboxMessage $message): ?string
    {
        foreach (Arr::flatten($message->data) as $value) {
            if (is_string($value) && self::isEmail(trim($value))) {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * Valid for PHP and for the mailer, which refuses a letter with an address it does not like.
     */
    private static function isEmail(string $value): bool
    {
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        try {
            new Address($value);
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    /**
     * The addresses from what is stored (a list) or typed (one a line, or with commas).
     *
     * @return list<string>
     */
    private static function recipients(mixed $value): array
    {
        $text = implode("\n", array_filter(Arr::wrap($value), is_string(...)));

        return array_values(array_unique(preg_split('/[\s,;]+/', $text, flags: PREG_SPLIT_NO_EMPTY) ?: []));
    }
}
