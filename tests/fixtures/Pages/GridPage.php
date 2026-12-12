<?php

namespace Tests\Fixtures\Pages;

use Closure;
use Hata\Pages\Page;
use Hata\Tables\Actions\Action;
use Hata\Tables\Columns\ImageColumn;
use Hata\Tables\Columns\Layout\Split;
use Hata\Tables\Columns\Layout\Stack;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * A page whose array records are drawn as a card grid (`contentGrid()`, `$grid`, which a test may change): a
 * full-width screenshot, a `Split` of the sortable name and the stars, a `Stack` with a muted kind line, an inline
 * Open button and a Pin item in the "⋮" menu, and `recordClasses()` marking Aurora.
 */
class GridPage extends Page
{
    /**
     * @var array<string, int>|string|null
     */
    public static array|string|null $grid = ['md' => 2, 'xl' => 3];

    public static ?string $width = null;

    public function title(): string
    {
        return 'Grid';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function contentGrid(): array|string|null
    {
        return static::$grid;
    }

    public function cardWidth(): ?string
    {
        return static::$width;
    }

    public function table(): array
    {
        return [
            ImageColumn::make('screenshot')->imageWidth('100%')->imageHeight('auto')
                ->extraImgAttributes(['class' => 'aspect-[3/2] object-cover'])
                ->placeholder('swatch', 'No screenshot'),
            Split::make([
                TextColumn::make('name')->sortable()->weight('semibold'),
                TextColumn::make('stars')->sortable()->grow(false),
            ])->from('md'),
            Stack::make([
                TextColumn::make('kind')->color('gray')->size('sm'),
            ])->space(2),
        ];
    }

    public function records(): array
    {
        return [
            'cedar' => ['name' => 'Cedar', 'stars' => 3, 'kind' => 'theme', 'screenshot' => 'https://example.test/cedar.png'],
            'aurora' => ['name' => 'Aurora', 'stars' => 5, 'kind' => 'theme', 'screenshot' => '/themes/aurora/screenshot.png'],
            'birch' => ['name' => 'Birch', 'stars' => 1, 'kind' => 'plugin', 'screenshot' => null],
        ];
    }

    public function recordActions(): array
    {
        return [
            Action::make('open')->label('Open')->button()->url(fn (Model $record): string => '/open/'.$record->getKey()),
            Action::make('pin')->label('Pin')->action(fn (Model $record): string => "Pinned {$record->getAttribute('name')}"),
        ];
    }

    public function recordClasses(): ?Closure
    {
        return fn (Model $record): ?string => $record->getKey() === 'aurora' ? 'ring-1 ring-accent' : null;
    }
}
