<?php

namespace Hata\Support\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps `style` on a paragraph or a heading only when it is one `text-align` the field allows, written the one way the
 * editor writes it (`text-align: center`); any other declaration, alone or beside it, drops the whole attribute.
 */
class TextAlignAttributeSanitizer implements AttributeSanitizerInterface
{
    /**
     * @param  list<string>  $alignments  the allowed values (`start`, `center`, `end`, `justify`)
     */
    public function __construct(private readonly array $alignments) {}

    public function getSupportedElements(): ?array
    {
        return ['p', 'h2', 'h3', 'h4'];
    }

    public function getSupportedAttributes(): ?array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if (preg_match('/\A\s*text-align\s*:\s*([a-z]+)\s*;?\s*\z/i', $value, $match) !== 1) {
            return null;
        }

        $alignment = strtolower($match[1]);

        return in_array($alignment, $this->alignments, true) ? 'text-align: '.$alignment : null;
    }
}
