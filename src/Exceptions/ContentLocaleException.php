<?php

namespace Hata\Exceptions;

use RuntimeException;

/**
 * A change to the site's content languages that was refused; the message is translated and shown to the user.
 */
class ContentLocaleException extends RuntimeException
{
    public static function unknown(): self
    {
        return new self(__('hata::site_settings.languages.errors.unknown'));
    }

    public static function alreadyAdded(): self
    {
        return new self(__('hata::site_settings.languages.errors.already_added'));
    }

    public static function notAdded(): self
    {
        return new self(__('hata::site_settings.languages.errors.not_added'));
    }

    public static function isDefault(): self
    {
        return new self(__('hata::site_settings.languages.errors.is_default'));
    }

    /**
     * The language still has content records (those in the trash included); the message says how many.
     */
    public static function hasContent(int $count): self
    {
        return new self(trans_choice('hata::site_settings.languages.errors.has_content', $count));
    }

    /**
     * A translatable resource still has records in the language (those in the trash included); the message names the
     * resource and says how many.
     */
    public static function resourceHasRecords(string $label, int $count): self
    {
        return new self(trans_choice('hata::site_settings.languages.errors.resource_has_records', $count, ['label' => $label]));
    }

    public static function inactive(): self
    {
        return new self(__('hata::site_settings.languages.errors.inactive'));
    }

    /**
     * The prefix is neither the language's code nor one of the prefixes the catalogue allows it.
     */
    public static function notAVariant(): self
    {
        return new self(__('hata::site_settings.languages.errors.not_a_variant'));
    }
}
