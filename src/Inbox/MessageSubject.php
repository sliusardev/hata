<?php

namespace Hata\Inbox;

use Hata\Support\Admin\RecordLink;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * The record a message is about: named in the page by a signed hidden field (`@hataFormRecord($record)`), so a visitor
 * can name no record but the one the page was drawn for, and read back when the message comes. The admin shows it by
 * `RecordLink`. The signature holds the record alone and has no end: a page may be cached.
 */
final class MessageSubject
{
    /**
     * The hidden field; its name starts with `_`, so it is never one of the message's own.
     */
    public const string FIELD = '_record';

    /**
     * The hidden field of a record; nothing without a stored record with a whole number for its key.
     */
    public static function field(?Model $record): Htmlable
    {
        $value = $record === null ? null : self::sign($record);

        return new HtmlString($value === null ? '' : '<input type="hidden" name="'.self::FIELD.'" value="'.e($value).'">');
    }

    /**
     * What the field holds: `type|key|signature`.
     */
    public static function sign(Model $record): ?string
    {
        $key = $record->getKey();

        return $record->exists && is_int($key) ? $record->getMorphClass()."|{$key}|".self::signature($record->getMorphClass(), $key) : null;
    }

    /**
     * The record a field names; null when the signature is not this site's or the record is gone (in the trash too):
     * the message is then taken as one about nothing. One query, only for a field that is signed.
     */
    public static function read(mixed $value): ?Model
    {
        $parts = is_string($value) ? explode('|', $value) : [];

        if (count($parts) !== 3 || preg_match('/\A[1-9]\d{0,18}\z/', $parts[1]) !== 1) {
            return null;
        }

        [$type, $key, $signature] = $parts;
        $class = RecordLink::modelOf($type);

        return $class !== null && hash_equals(self::signature($type, (int) $key), $signature)
            ? $class::query()->find((int) $key)
            : null;
    }

    private static function signature(string $type, int $key): string
    {
        return hash_hmac('sha256', "hata-form-record|{$type}|{$key}", (string) config('app.key'));
    }
}
