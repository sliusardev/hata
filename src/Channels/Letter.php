<?php

namespace Hata\Channels;

/**
 * An email already written and drawn, for `EmailChannel`.
 */
final readonly class Letter
{
    public function __construct(
        public string $subject,
        public string $html,
        public string $text,
        public ?string $replyTo = null,
        /** The chosen layout could not be used and the package's first drew it. */
        public bool $fellBack = false,
    ) {}
}
