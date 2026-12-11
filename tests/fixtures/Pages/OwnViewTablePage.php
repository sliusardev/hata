<?php

namespace Tests\Fixtures\Pages;

use Closure;
use Hata\Pages\Page;
use Hata\Tables\Actions\Action;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\SelectFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;

/**
 * A page with a table of array records and a view of its own, which draws the table with `{{ $this->table }}` under
 * its own header: a filter, an inline confirmed action and `recordClasses()` that read the page's `$highlighted`.
 */
class OwnViewTablePage extends Page
{
    /**
     * The key of the row `recordClasses()` marks (read by its closure, through `$this`).
     */
    public string $highlighted = 'aurora';

    public function title(): string
    {
        return 'Own view table';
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
        return [SelectFilter::make('kind')->options(['theme' => 'Theme', 'plugin' => 'Plugin'])];
    }

    public function records(): array
    {
        return [
            'aurora' => ['name' => 'Aurora', 'kind' => 'theme'],
            'birch' => ['name' => 'Birch', 'kind' => 'plugin'],
        ];
    }

    public function recordActions(): array
    {
        return [
            Action::make('activate')->label('Activate')->button()->requiresConfirmation()
                ->action(fn (Model $record): string => "Activated {$record->getAttribute('name')}"),
        ];
    }

    public function recordClasses(): ?Closure
    {
        return fn (Model $record): ?array => $record->getKey() === $this->highlighted ? ['ring-2' => true, 'ring-accent' => true] : null;
    }

    public function render(): View
    {
        return view()->file(dirname(__DIR__).'/views/pages/own-view-table.blade.php');
    }
}
