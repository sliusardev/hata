<?php

namespace Hata\Support\Resources;

use Hata\Models\Media;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Model;

/**
 * The pictures of resource records a public page shows (the record's, its children's, a list's), from the media
 * column each resource names (`PublicAddress::image()`), loaded in one query for every record of every resource
 * given, with any other files the page asks for (the record's public `MediaFile` and `Gallery` fields). Each record
 * gets the relation `publicImage` (`$record->publicImage`): its image, or null without one, with a file that is not an
 * image, or for a resource without an image column.
 */
final class ResourceImages
{
    /**
     * The relation the image is set on.
     */
    public const string RELATION = 'publicImage';

    public function __construct(private readonly Resources $resources) {}

    /**
     * @param  list<array{\Hata\Resources\Resource|null, iterable<Model>}>  $groups  each resource with its records
     * @param  list<int>  $more  other files to read in the same query
     * @return array<int, Media> the files of `$more` that exist, by id
     */
    public function load(array $groups, array $more = []): array
    {
        $ids = array_fill_keys($more, true);

        foreach ($groups as [$resource, $records]) {
            $column = $this->column($resource);

            foreach ($records as $record) {
                $id = $column === null ? null : $record->getAttribute($column);

                if (is_numeric($id)) {
                    $ids[(int) $id] = true;
                }
            }
        }

        $files = $ids === [] ? collect() : Media::query()->select(Media::PUBLIC_COLUMNS)->whereKey(array_keys($ids))->get()->keyBy('id');

        foreach ($groups as [$resource, $records]) {
            $column = $this->column($resource);

            foreach ($records as $record) {
                $file = $column === null ? null : $files->get((int) $record->getAttribute($column));
                $record->setRelation(self::RELATION, $file instanceof Media && $file->isImage() ? $file : null);
            }
        }

        // by key, not Eloquent's only(), which matches primary keys and numbers the result from 0
        return array_intersect_key($files->all(), array_flip($more));
    }

    private function column(?Resource $resource): ?string
    {
        return $resource === null ? null : $this->resources->address($resource)?->imageColumn();
    }
}
