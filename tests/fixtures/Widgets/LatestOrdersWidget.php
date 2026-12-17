<?php

namespace Tests\Fixtures\Widgets;

use App\Models\Order;
use Hata\Tables\Actions\Action;
use Hata\Tables\Columns\TextColumn;
use Hata\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Test-only table widget, as a site writes one: the latest orders, a link per row and a record action.
 */
class LatestOrdersWidget extends TableWidget
{
    public static string $model = Order::class;

    protected ?string $heading = 'Latest-Orders';

    /**
     * What `perPage()` answers; a test resets it.
     */
    public static int|false $pages = 5;

    /**
     * The only title the widget's query reaches, or null for every order; a test resets it.
     */
    public static ?string $only = null;

    /**
     * The newest orders only, as a site's `perPage(false)` widget limits its query; null for all.
     */
    public static ?int $limit = null;

    /**
     * Whether the action `archive` is allowed; a test resets it.
     */
    public static bool $allowArchive = true;

    /**
     * The keys `archive` ran on, with the widget it ran on as `$this`.
     *
     * @var list<array{0: int|string, 1: string}>
     */
    public static array $archived = [];

    public function table(): array
    {
        return [
            TextColumn::make('title')->label('Order-Title')->sortable(),
            TextColumn::make('created_at')->label('Placed-At')->date(),
        ];
    }

    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->when(self::$only !== null, fn (Builder $query) => $query->where('title', self::$only))
            ->when(self::$limit !== null, fn (Builder $query) => $query->latest('id')->limit((int) self::$limit));
    }

    public function perPage(): int|false
    {
        return self::$pages;
    }

    public function getRecordUrl(Model $record): ?string
    {
        return 'https://example.com/orders/'.$record->getKey();
    }

    public function recordActions(): array
    {
        return [
            Action::make('archive')
                ->label('Archive-Action')
                ->button()
                ->authorize(fn (): bool => self::$allowArchive)
                ->action(function (Model $record): string {
                    self::$archived[] = [$record->getKey(), static::class];

                    return 'Archived-Toast';
                }),
        ];
    }
}
