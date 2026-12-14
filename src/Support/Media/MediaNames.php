<?php

namespace Hata\Support\Media;

use Hata\Models\Media;
use Hata\Support\PublicSite\Slugs;

final class MediaNames
{
    /**
     * A slugged file name with the given extension that no other media row uses: "name.ext", "name-2.ext", ...
     */
    public static function unique(string $originalName, string $extension, ?int $ignoreId = null): string
    {
        $base = Slugs::from(pathinfo($originalName, PATHINFO_FILENAME), 'uk');
        $base = $base === '' ? 'file' : $base;

        $taken = fn (string $name): bool => Media::query()
            ->where('name', $name)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        $name = "{$base}.{$extension}";

        for ($suffix = 2; $taken($name); $suffix++) {
            $name = "{$base}-{$suffix}.{$extension}";
        }

        return $name;
    }
}
