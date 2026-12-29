<?php

namespace Hata\Support\Admin;

use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The record a row is about, by its `subject` morph relation (a form's message, a payment), as the admin shows it.
 */
final class RecordLink
{
    /**
     * Its title and, for who may open it, its page. Null for a row about nothing; a title of null for a record that is
     * gone, or whose package is.
     *
     * @return array{title: string|null, url: string|null}|null
     */
    public static function to(Model $row, ?HataUser $user): ?array
    {
        $id = $row->getAttribute('subject_id');

        if ($id === null) {
            return null;
        }

        $record = self::modelOf($row->getAttribute('subject_type')) === null ? null : $row->getRelationValue('subject');

        if (! $record instanceof Model) {
            return ['title' => null, 'url' => null];
        }

        $resource = self::resourceOf($record);

        if ($resource === null) {
            return ['title' => class_basename($record).' #'.$id, 'url' => null];
        }

        $opens = $user !== null && $resource->hasPage('edit') && ($resource->allows('view', $user, $record) || $resource->allows('edit', $user, $record));

        return ['title' => $resource->getRecordTitle($record), 'url' => $opens ? $resource->getUrl('edit', ['record' => $record->getKey()]) : null];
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
     * Content types share a model, so a content record is asked for its own.
     */
    private static function resourceOf(Model $record): ?Resource
    {
        return $record instanceof Entry ? app(ContentTypes::class)->find($record->type) : app(Resources::class)->forModel($record);
    }
}
