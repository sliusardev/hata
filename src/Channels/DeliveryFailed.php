<?php

namespace Hata\Channels;

use Hata\Support\Translation\VendorTranslations;
use RuntimeException;

/**
 * An attempt of a channel that did not go through, with a reason the admin may read: a translation key (told `:code`) or
 * plain text. The reason is stored and shown, so nothing of the message and no token goes into it. `$final`: trying
 * again cannot help. `$retryAfter`: seconds the other side asks to wait.
 */
final class DeliveryFailed extends RuntimeException
{
    public function __construct(string $reason, public readonly ?int $responseCode = null, public readonly bool $final = false, public readonly ?int $retryAfter = null)
    {
        parent::__construct($reason);
    }

    /**
     * The reason in the current language.
     */
    public function text(): string
    {
        return self::translate($this->getMessage(), $this->responseCode);
    }

    public static function translate(string $reason, ?int $code): string
    {
        return VendorTranslations::label($reason, ['code' => (string) $code]);
    }
}
