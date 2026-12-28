<?php

namespace Hata\Inbox;

use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Models\InboxMessage;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\HtmlString;

/**
 * The record a message is about: named in the page by a signed hidden field (`@hataFormRecord($record)`), so a visitor
 * can name no record but the one the page was drawn for, read back when the message comes, and shown in the admin by
 * its resource. The signature holds the record alone and has no end: a page may be cached.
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
        $class = self::modelOf($type);

        return $class !== null && hash_equals(self::signature($type, (int) $key), $signature)
            ? $class::query()->find((int) $key)
            : null;
    }

    /**
     * The model of a stored type; null when the site has it no more (a package removed).
     *
     * @return class-string<Model>|null
     */
    public static function modelOf(?string $type): ?string
    {
        $class = $type === null || $type === '' ? null : Relation::getMorphedModel($type) ?? $type;

        return $class !== null && is_subclass_of($class, Model::class) ? $class : null;
    }

    /**
     * What the admin shows of a message's record: its title and, for who may open it, its page. Null for a message
     * about nothing; a title of null for a record that is gone.
     *
     * @return array{title: string|null, url: string|null}|null
     */
    public static function show(InboxMessage $message, ?HataUser $user): ?array
    {
        if ($message->subject_id === null) {
            return null;
        }

        $record = self::modelOf($message->subject_type) === null ? null : $message->subject;

        if ($record === null) {
            return ['title' => null, 'url' => null];
        }

        $resource = self::resourceOf($record);

        if ($resource === null) {
            return ['title' => class_basename($record).' #'.$message->subject_id, 'url' => null];
        }

        $opens = $user !== null && $resource->hasPage('edit') && ($resource->allows('view', $user, $record) || $resource->allows('edit', $user, $record));

        return ['title' => $resource->getRecordTitle($record), 'url' => $opens ? $resource->getUrl('edit', ['record' => $record->getKey()]) : null];
    }

    /**
     * Content types share a model, so a content record is asked for its own.
     */
    private static function resourceOf(Model $record): ?Resource
    {
        return $record instanceof Entry ? app(ContentTypes::class)->find($record->type) : app(Resources::class)->forModel($record);
    }

    private static function signature(string $type, int $key): string
    {
        return hash_hmac('sha256', "hata-form-record|{$type}|{$key}", (string) config('app.key'));
    }
}
