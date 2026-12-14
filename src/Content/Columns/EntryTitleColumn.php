<?php

namespace Hata\Content\Columns;

use Hata\Content\ContentType;
use Hata\Tables\Columns\ViewColumn;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The title of a content type's list row (`ContentType::table()`): the image's thumbnail when the type has the image
 * part (the page's images read in one query, with only the columns a thumbnail needs), the title, the home page's
 * badge on the pages type, the state on a narrow screen (where the Status column is hidden) and the record's public
 * address under it. Drawn by `partials/admin/lists/columns/content/title`.
 */
final class EntryTitleColumn extends ViewColumn
{
    private bool $withImage = false;

    /**
     * The type whose records the column shows: whether it reads their images.
     */
    public function forType(ContentType $type): static
    {
        $this->withImage = $type->supports('image');
        $this->view('hata::partials.admin.lists.columns.content.title');

        return $this;
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function with(): array
    {
        return $this->withImage
            ? ['image' => fn (BelongsTo $image) => $image->select(['id', 'key', 'name', 'disk', 'thumb_path', 'kind', 'mime', 'version'])]
            : [];
    }
}
