<?php

namespace Hata\Support\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps a video embed's attributes only in the shapes a provider gives: `data-embed` is `youtube` or `vimeo`, `data-id`
 * and `data-hash` match the patterns below. Whether the id fits its provider is BodySanitizer's check, after this one,
 * as an attribute sanitizer sees one attribute at a time.
 */
class EmbedAttributeSanitizer implements AttributeSanitizerInterface
{
    public const PROVIDERS = ['youtube', 'vimeo'];

    public const YOUTUBE_ID = '/\A[A-Za-z0-9_-]{6,20}\z/';

    public const VIMEO_ID = '/\A\d{6,12}\z/';

    public const HASH = '/\A[a-f0-9]{6,20}\z/';

    public function getSupportedElements(): ?array
    {
        return ['figure'];
    }

    public function getSupportedAttributes(): ?array
    {
        return ['data-embed', 'data-id', 'data-hash'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $valid = match ($attribute) {
            'data-embed' => in_array($value, self::PROVIDERS, true),
            'data-id' => preg_match(self::YOUTUBE_ID, $value) === 1 || preg_match(self::VIMEO_ID, $value) === 1,
            'data-hash' => preg_match(self::HASH, $value) === 1,
            default => false,
        };

        return $valid ? $value : null;
    }

    /**
     * Whether an embed's id (and hash, which only an unlisted Vimeo video has) fits its provider.
     */
    public static function fits(string $provider, string $id, ?string $hash): bool
    {
        return match ($provider) {
            'youtube' => preg_match(self::YOUTUBE_ID, $id) === 1 && $hash === null,
            'vimeo' => preg_match(self::VIMEO_ID, $id) === 1 && ($hash === null || preg_match(self::HASH, $hash) === 1),
            default => false,
        };
    }
}
