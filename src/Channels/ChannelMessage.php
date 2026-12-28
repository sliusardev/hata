<?php

namespace Hata\Channels;

use Hata\Support\Localization\ContentLocales;

/**
 * What a channel sends, whatever it is about: whoever has something to tell (a public form, a shop's order) makes one,
 * and no channel knows where it came from. The words are in the site's language, since the request may be in the
 * visitor's. Nothing is escaped: a channel escapes for the place it writes to.
 */
final readonly class ChannelMessage
{
    /**
     * @param  string  $title  one line: "New message #312: Contact"
     * @param  array<array-key, string>  $fields  name => text, as a person reads them
     * @param  string|null  $url  where to open it, an address in the admin
     * @param  string|null  $pageUrl  the public page it came from; what a visitor's browser said, so not to be trusted
     * @param  string|null  $replyTo  the email address of who wrote, a valid one
     * @param  string  $event  what happened, for programs: `message.created`
     * @param  array<string, mixed>  $payload  the same for programs, as JSON beside `event`
     * @param  string|null  $short  the whole text for a messenger, in place of the title and the fields; may hold `MessengerMarks`
     * @param  Letter|null  $letter  the whole email, in place of the one `EmailChannel` makes of the fields
     */
    public function __construct(
        public string $title,
        public array $fields = [],
        public ?string $url = null,
        public ?string $pageUrl = null,
        public ?string $replyTo = null,
        public string $event = 'message.created',
        public array $payload = [],
        public ?string $short = null,
        public ?Letter $letter = null,
    ) {}

    /**
     * The message as plain text: the title, the fields a line each, the page and the link; with a short text, it and the
     * link.
     *
     * @param  int|null  $max  the longest text, in UTF-16 units (as Telegram counts; never fewer than the characters): the
     *                         fields are cut, a page's address that leaves them no room is left out, the link stays
     */
    public function text(?int $max = null): string
    {
        $locale = app(ContentLocales::class)->interfaceDefault();
        $link = $this->url === null ? null : __('hata::inbox.mail.open', locale: $locale).': '.$this->url;

        if ($this->short !== null) {
            // a record of any kind, not a message
            $link = $this->url === null ? null : $this->linkLabel().': '.$this->url;
            $short = MessengerMarks::strip($this->short);
            $short = $max === null ? $short : self::cut($short, $max - self::length((string) $link) - 2);

            return implode("\n\n", array_filter([$short, (string) $link], fn (string $part): bool => $part !== ''));
        }

        $fields = [];

        foreach ($this->fields as $name => $text) {
            $fields[] = $name.': '.$text;
        }

        $body = implode("\n", $fields);
        $page = $this->pageUrl === null ? null : __('hata::inbox.mail.page', locale: $locale).': '.$this->pageUrl;
        $foot = implode("\n", array_filter([$page, $link]));

        if ($max !== null) {
            $room = $max - self::length($this->title) - self::length($foot) - 4;

            // the visitor's browser names the page, so its address must not push the fields out
            if ($page !== null && $room < intdiv($max, 4) && self::length($body) > $room) {
                $foot = (string) $link;
                $room = $max - self::length($this->title) - self::length($foot) - 4;
            }

            $body = self::cut($body, $room);
        }

        return implode("\n\n", array_filter([$this->title, $body, $foot], fn (string $part): bool => $part !== ''));
    }

    /**
     * The short text as HTML with `<b>` and `<code>`, everything else escaped, without the link; null for a message
     * without a short text.
     *
     * @param  int|null  $max  the longest text without its tags, in UTF-16 units
     */
    public function html(?int $max = null): ?string
    {
        return $this->short === null ? null : MessengerMarks::html($max === null ? $this->short : self::cut($this->short, $max));
    }

    /**
     * What the link of a message with a short text is called.
     */
    public function linkLabel(): string
    {
        return (string) __('hata::outbox.open', locale: app(ContentLocales::class)->interfaceDefault());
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

        if ($max < 2) {
            return '';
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
