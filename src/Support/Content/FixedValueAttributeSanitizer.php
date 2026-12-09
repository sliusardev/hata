<?php

namespace Hata\Support\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps the editor's layout attributes only with the values the editor writes: a figure's `data-align`, `data-width`
 * and `data-wrap` (`true`), the `data-type` of a collapsible section's content, and a table cell's `colspan` and `rowspan`
 * (a whole number from 1 to 100).
 */
class FixedValueAttributeSanitizer implements AttributeSanitizerInterface
{
    private const VALUES = [
        'data-align' => ['start', 'center', 'end'],
        'data-width' => ['25', '50', '75', '100'],
        'data-wrap' => ['true'],
        'data-type' => ['details-content'],
    ];

    public function getSupportedElements(): ?array
    {
        return ['figure', 'div', 'td', 'th'];
    }

    public function getSupportedAttributes(): ?array
    {
        return ['data-align', 'data-width', 'data-wrap', 'data-type', 'colspan', 'rowspan'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if ($attribute === 'colspan' || $attribute === 'rowspan') {
            return preg_match('/\A(?:[1-9][0-9]?|100)\z/', $value) === 1 ? $value : null;
        }

        return in_array($value, self::VALUES[$attribute] ?? [], true) ? $value : null;
    }
}
