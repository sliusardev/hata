<?php

namespace Hata\Exports;

use Hata\Resources\Resource;
use Hata\Support\PublicSite\Slugs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What a list's records look like in a file (Filament's `Exporter`). A resource names one in `$exporter`, and its list
 * gets "Export" over the rows and for the ticked ones, for users with the permission `<key>.export`.
 */
abstract class Exporter
{
    /**
     * The columns in the file's order; the user may leave some out in the dialog.
     *
     * @return list<ExportColumn>
     */
    abstract public static function getColumns(): array;

    /**
     * The site's own changes to the list's query: a narrower set, relations the `state()` closures read.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function modifyQuery(Builder $query): Builder
    {
        return $query;
    }

    /**
     * The file's name without its extension.
     */
    public static function getFileName(Resource $resource): string
    {
        $name = Slugs::from($resource->pluralModelLabel(), app()->getLocale());

        return ($name !== '' ? $name : $resource->key()).'-'.now((string) config('hata.panel.timezone'))->format('Y-m-d-Hi');
    }
}
