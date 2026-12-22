<?php

namespace Hata\Inbox;

use Hata\Blocks\MenuLink;
use Hata\Models\InboxMessage;
use Illuminate\Support\Arr;
use Symfony\Component\Mime\Address;
use Throwable;

/**
 * The addresses and phones in what a visitor typed, and the links that are safe to make of them.
 */
final class Contacts
{
    /**
     * The first valid address among the fields.
     */
    public static function email(InboxMessage $message): ?string
    {
        return self::first($message, self::isEmail(...));
    }

    /**
     * What to answer the message by: its first address, else its first phone.
     */
    public static function of(InboxMessage $message): ?string
    {
        return self::email($message) ?? self::first($message, self::isPhone(...));
    }

    /**
     * Valid for PHP and for the mailer, which refuses a letter with an address it does not like.
     */
    public static function isEmail(string $value): bool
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
     * Digits with the usual signs between them: 7 to 15 after a "+", at least 9 without it, so a date or a price is
     * no phone.
     */
    public static function isPhone(string $value): bool
    {
        $digits = strlen((string) preg_replace('/\D/', '', $value));

        return preg_match('~^\+?[0-9 ().\-]+$~D', $value) === 1 && $digits >= (str_starts_with($value, '+') ? 7 : 9) && $digits <= 15;
    }

    /**
     * The link a whole text is: an address, a phone or a web page (http, https). Null for anything else.
     */
    public static function href(string $text): ?string
    {
        $text = trim($text);

        return match (true) {
            self::isEmail($text) => self::mailto($text),
            self::isPhone($text) => 'tel:'.preg_replace('/[^0-9+]/', '', $text),
            preg_match('~^https?://[^\s<>"\'\\\\]+$~iuD', $text) === 1 && MenuLink::isAllowedUrl($text) => $text,
            default => null,
        };
    }

    /**
     * Encoded: a valid address may hold `?` and `&`, which would add headers to the letter.
     */
    public static function mailto(string $email): string
    {
        return 'mailto:'.str_replace('%40', '@', rawurlencode($email));
    }

    /**
     * @param  callable(string): bool  $is
     */
    private static function first(InboxMessage $message, callable $is): ?string
    {
        foreach (Arr::flatten($message->data) as $value) {
            if (is_string($value) && $is(trim($value))) {
                return trim($value);
            }
        }

        return null;
    }
}
