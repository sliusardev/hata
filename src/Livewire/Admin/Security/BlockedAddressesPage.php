<?php

namespace Hata\Livewire\Admin\Security;

use Hata\Actions\Action;
use Hata\Contracts\HataUser;
use Hata\Models\BlockedAddress;
use Hata\Pages\Page;
use Hata\Security\Blocklist;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The Blocked addresses tab of the Security cluster: the blocks that have not ended.
 */
final class BlockedAddressesPage extends Page
{
    public static string $model = BlockedAddress::class;

    public function title(): string
    {
        return (string) __('hata::security.blocked.title');
    }

    public function navigationIcon(): string
    {
        return 'no-symbol';
    }

    public function navigationSort(): int
    {
        return 30;
    }

    public function cluster(): string
    {
        return SecurityCluster::class;
    }

    public function slug(): string
    {
        return 'blocked';
    }

    public function permission(): string
    {
        return 'security.view';
    }

    public function getHeaderWidgets(): array
    {
        return [NoAutomaticBlocking::class];
    }

    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user')->whereIn('id', BlockedAddress::active()->select('id'));
    }

    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function table(): array
    {
        return [
            TextColumn::make('network')
                ->label('hata::security.blocked.network')
                ->formatStateUsing(fn (mixed $state, Model $record): string => $record instanceof BlockedAddress ? $record->label() : ''),
            TextColumn::make('reason')->label('hata::security.blocked.reason')->limit(60)->visibleFrom('md'),
            // a null reaches no formatter, so "for good" is read from the record
            TextColumn::make('id')->label('hata::security.blocked.until')->formatStateUsing(fn (mixed $state, Model $record): string => self::until($record)),
            TextColumn::make('user.name')->label('hata::security.blocked.who')->visibleFrom('lg'),
            TextColumn::make('created_at')->label('hata::security.blocked.when')->date()->sortable()->visibleFrom('lg'),
        ];
    }

    public function getHeaderActions(): array
    {
        return [BlockAddress::make()];
    }

    public function recordActions(): array
    {
        return [
            Action::make('unblock')
                ->label('hata::security.blocked.unblock')
                ->icon('lock-open')
                ->authorize('security.manage')
                ->requiresConfirmation()
                ->modalHeading('hata::security.blocked.unblock_heading')
                ->modalDescription(fn (Model $record): string => (string) __('hata::security.blocked.unblock_text', ['address' => $record instanceof BlockedAddress ? $record->label() : '']))
                ->modalSubmitActionLabel('hata::security.blocked.unblock')
                ->action(function (Model $record, HataUser $user): string {
                    if ($record instanceof BlockedAddress) {
                        app(Blocklist::class)->remove($record, $user);
                    }

                    return (string) __('hata::security.blocked.unblocked');
                }),
        ];
    }

    public function emptyStateHeading(): string
    {
        return 'hata::security.blocked.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::security.blocked.empty.text';
    }

    public function emptyStateIcon(): string
    {
        return 'no-symbol';
    }

    private static function until(Model $record): string
    {
        $until = $record->getAttribute('until');

        return $until instanceof Carbon ? $until->copy()->tz((string) config('hata.panel.timezone'))->isoFormat('ll, LT') : (string) __('hata::security.blocked.terms.forever');
    }
}
