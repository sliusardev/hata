<?php

namespace Tests\Fixtures\Pages;

use Hata\Hata;
use Hata\Pages\Page;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\SelectFilter;

/**
 * A page whose filters read the resources while the pages registry is built: the users resource's label names the
 * filter. What a site's page may do in `filters()`, `table()`, `recordActions()` or `permission()`.
 */
class ResourcesReadingPage extends Page
{
    public function key(): string
    {
        return 'resources-reading';
    }

    public function title(): string
    {
        return 'Resources reading';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }

    public function filters(): array
    {
        return [
            SelectFilter::make('kind')->label((string) Hata::resources()->get('users')?->pluralModelLabel())->options(['a' => 'A']),
        ];
    }

    public function records(): array
    {
        return ['one' => ['name' => 'One', 'kind' => 'a']];
    }
}
