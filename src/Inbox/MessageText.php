<?php

namespace Hata\Inbox;

use Hata\Hata;
use Hata\Models\InboxMessage;
use Hata\Support\Localization\ContentLocales;

/**
 * A message as plain text, the same in a letter and in a messenger: what it is, the fields, the page it came from and a
 * link to it in the admin. In the site's language: the request may be in the visitor's. Nothing is escaped.
 */
final class MessageText
{
    /**
     * @param  int|null  $max  the longest text, in UTF-16 units (as Telegram counts; never fewer than the characters): the
     *                         fields are cut, the link stays
     */
    public static function of(InboxMessage $message, ?int $max = null): string
    {
        $locale = app(ContentLocales::class)->interfaceDefault();
        $adminUrl = self::adminUrl($message);
        $fields = [];

        foreach ($message->filledFields() as $name => $text) {
            $fields[] = $name.': '.$text;
        }

        $head = self::heading($message, $locale);
        $body = implode("\n", $fields);
        $foot = implode("\n", array_filter([
            $message->page_url === null ? null : __('hata::inbox.mail.page', locale: $locale).': '.$message->page_url,
            $adminUrl === null ? null : __('hata::inbox.mail.open', locale: $locale).': '.$adminUrl,
        ]));

        if ($max !== null) {
            // the form's name and the page's address have their own limits, 255 and 2048
            $body = self::cut($body, $max - self::length($head) - self::length($foot) - 4);
        }

        return implode("\n\n", array_filter([$head, $body, $foot], fn (string $part): bool => $part !== ''));
    }

    public static function heading(InboxMessage $message, ?string $locale = null): string
    {
        return (string) __('hata::inbox.mail.subject', ['number' => $message->number, 'form' => $message->form->name], $locale);
    }

    /**
     * The message in the admin; null for a made-up one. On the site's own address (`app.url`): the request may be the
     * visitor's, who chooses its host.
     */
    public static function adminUrl(InboxMessage $message): ?string
    {
        return $message->exists
            ? rtrim((string) config('app.url'), '/').Hata::panel('admin')->route('form-messages.edit', ['record' => $message->id], absolute: false)
            : null;
    }

    /**
     * The start of the text that fits, ending with "…"; a character of several code points (an emoji, a letter with
     * its accent) stays whole.
     */
    private static function cut(string $text, int $max): string
    {
        if (self::length($text) <= $max) {
            return $text;
        }

        $points = $max - 1;

        do {
            $start = (string) grapheme_extract($text, $points, GRAPHEME_EXTR_MAXCHARS);
            // a code point is one unit or two
            $points = mb_strlen($start) - max(1, intdiv(self::length($start) - ($max - 1) + 1, 2));
        } while (self::length($start) > $max - 1);

        return $start.'…';
    }

    private static function length(string $text): int
    {
        return intdiv(strlen((string) mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }
}
