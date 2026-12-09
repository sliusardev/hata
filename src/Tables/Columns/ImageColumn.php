<?php

namespace Hata\Tables\Columns;

/**
 * A column of a media id, drawn as the file's thumbnail (`ImageColumn::make('photo_id')`); the page's files are read
 * in one query.
 */
class ImageColumn extends Column
{
    protected string $format = 'image';
}
