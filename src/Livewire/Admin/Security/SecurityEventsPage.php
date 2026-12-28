<?php

namespace Hata\Livewire\Admin\Security;

use Hata\Models\SecurityEvent;
use Hata\Pages\Page;
use Hata\Security\SecurityEventType;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Hata\Tables\Filters\DateFilter;
use Hata\Tables\Filters\SelectFilter;
use Hata\Tables\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The Events tab of the Security cluster: what was refused and what was done, a row an hour for each visitor. An address is
 * blocked from its row.
 */
final class SecurityEventsPage extends Page
{
    /**
     * The tab of the visitors' addresses of the last day, the most repeated first.
     */
    public const string BUSIEST = 'busiest';

    public static string $model = SecurityEvent::class;

    public function title(): string
    {
        return (string) __('hata::security.events_page.title');
    }

    public function navigationIcon(): string
    {
        return 'clipboard-document-list';
    }

    public function navigationSort(): int
    {
        return 20;
    }

    public function cluster(): string
    {
        return SecurityCluster::class;
    }

    public function slug(): string
    {
        return 'events';
    }

    public function permission(): string
    {
        return 'security.view';
    }

    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    public function defaultSort(): array
    {
        return [$this->openTabKey() === self::BUSIEST ? 'count' : 'last_at', 'desc'];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('hata::security.events_page.tabs.all'),
            self::BUSIEST => Tab::make('hata::security.events_page.tabs.busiest')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('ip', '!=', '')->where('last_at', '>', now()->subDay())),
        ];
    }

    public function table(): array
    {
        return [
            ViewColumn::make('type')->view('hata::partials.admin.security.event-cell')->label('hata::security.events_page.what'),
            TextColumn::make('ip')
                ->label('hata::security.events_page.address')
                ->formatStateUsing(fn (?string $state, Model $record): string => $record instanceof SecurityEvent ? $record->address() ?? '—' : '')
                ->visibleFrom('md'),
            TextColumn::make('user.name')->label('hata::security.events_page.who')->visibleFrom('lg'),
            TextColumn::make('count')->label('hata::security.events_page.count')->sortable()->visibleFrom('md'),
            ViewColumn::make('last_at')->view('hata::partials.admin.security.time-cell')->label('hata::security.events_page.when')->sortable()->visibleFrom('md'),
        ];
    }

    public function filters(): array
    {
        $types = SecurityEventType::cases();

        return [
            SelectFilter::make('type')
                ->label('hata::security.events_page.what')
                ->options(array_combine(array_column($types, 'value'), array_map(fn (SecurityEventType $type): string => 'hata::security.events.'.$type->value, $types))),
            DateFilter::make('last_at')->label('hata::security.events_page.when'),
        ];
    }

    public function recordActions(): array
    {
        return [BlockAddress::make(fn (Model $record): ?string => $record->getAttribute('ip') ?: null)];
    }

    public function emptyStateHeading(): string
    {
        return 'hata::security.events_page.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::security.events_page.empty.text';
    }

    public function emptyStateIcon(): string
    {
        return 'shield-check';
    }
}
