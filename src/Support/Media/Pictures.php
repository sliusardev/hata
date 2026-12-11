<?php

namespace Hata\Support\Media;

use Hata\Models\Media;

/**
 * Every picture of a public record in one list, for a page that shows them together (a product gallery): the lists in
 * the order given (the record's own image first, then its galleries), each file once. No query: the files are loaded.
 */
final class Pictures
{
    /**
     * @param  iterable<Media|null|iterable<Media>>  $lists  each an image, null, or a list of images
     * @return list<Media>
     */
    public static function of(iterable $lists): array
    {
        $pictures = [];

        foreach ($lists as $list) {
            foreach ($list instanceof Media ? [$list] : ($list ?? []) as $picture) {
                $pictures[$picture->id] ??= $picture;
            }
        }

        return array_values($pictures);
    }
}
