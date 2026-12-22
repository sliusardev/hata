<?php

namespace Hata\Redirects;

/**
 * Where a redirect leads: a path on this site, kept as typed, or a full `http(s)` address. A full address of this
 * site becomes its path. Anything a browser could read as another site (`//evil.com`, `/\evil.com`) is refused.
 */
final readonly class NewAddress
{
    private function __construct(public string $text) {}

    /**
     * @throws InvalidAddress
     */
    public static function parse(string $text): self
    {
        $text = trim($text, ' ');

        if ($text === '') {
            throw new InvalidAddress('target_empty', 'target');
        }

        if (! mb_check_encoding($text, 'UTF-8') || preg_match('/[\x00-\x1F\x7F\\\\]/', $text) === 1) {
            throw new InvalidAddress('target_invalid', 'target');
        }

        if (mb_strlen($text) > OldAddress::MAX) {
            throw new InvalidAddress('too_long', 'target');
        }

        $text = OwnSite::strip($text) ?? $text;

        // the host without a user name before it: `https://this-site.com@evil.com` reads as this site
        if (preg_match('#^/(?!/)#', $text) !== 1 && preg_match('#^https?://[^/?\#@\s]+(?:[/?\#]|$)#iu', $text) !== 1) {
            throw new InvalidAddress('target_invalid', 'target');
        }

        if (str_starts_with($text, '/')) {
            // a browser takes `/x/../old` for `/old`
            if (preg_match('#/(?:\.|%2e){1,2}(?=[/?\#]|$)#i', explode('?', explode('#', $text)[0])[0]) === 1) {
                throw new InvalidAddress('target_invalid', 'target');
            }

            try {
                OldAddress::parse($text);
            } catch (InvalidAddress $refused) {
                throw new InvalidAddress($refused->reason === 'too_long' ? 'too_long' : 'target_invalid', 'target');
            }
        }

        return new self($text);
    }

    /**
     * The same address as one that may be redirected itself, or null on another site.
     */
    public function asOld(): ?OldAddress
    {
        return str_starts_with($this->text, '/') ? OldAddress::parse($this->text) : null;
    }

    /**
     * With the query of the address that led here, unless it has one of its own or would grow too long.
     */
    public function withQuery(?string $query): self
    {
        [$address, $fragment] = [...explode('#', $this->text, 2), null];

        if ($query === null || $query === '' || str_contains($address, '?')) {
            return $this;
        }

        try {
            return self::parse($address.'?'.$query.($fragment === null ? '' : '#'.$fragment));
        } catch (InvalidAddress) {
            return $this;
        }
    }

    /**
     * The value of the `Location` header.
     */
    public function location(): string
    {
        $url = str_starts_with($this->text, '/') ? OwnSite::root().$this->text : $this->text;

        return (string) preg_replace_callback('/[^\x21-\x7E]|["<>^`{|}]/', fn (array $match): string => rawurlencode($match[0]), $url);
    }
}
