<?php

namespace Hata\Livewire\Admin\Security;

use Hata\Actions\Action;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\SignUp;
use Hata\Notifications\Notification;
use Hata\Pages\Page;
use Hata\Security\MailPause;
use Hata\Security\SecurityEventType;
use Hata\Security\SecurityLog;
use Hata\Security\UnconfirmedAccounts;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Hata\Tables\Filters\SelectFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

/**
 * The Sign-ups tab of the Security cluster: who signed up themselves, and the clean-up of the accounts that never
 * confirmed their email, from the time and the address the list shows.
 *
 * The clean-up goes in steps of a few seconds, each a request of its own, so thousands of accounts time nothing out. What it
 * covers is settled when it is confirmed: who signs up later, or what the list shows meanwhile, changes nothing.
 */
final class SignUpsPage extends Page
{
    /**
     * The spans the list may be narrowed to, in hours.
     */
    private const array SPANS = ['1h' => 1, '24h' => 24, '7d' => 168, '30d' => 720];

    private const int STEP_SECONDS = 8;

    public static string $model = SignUp::class;

    /**
     * The one address the list shows.
     */
    #[Locked]
    public ?string $address = null;

    /**
     * The clean-up under way.
     *
     * @var array{since: int|null, address: string|null, last: int, after: int, total: int, deleted: int, spared: int}|null
     */
    #[Locked]
    public ?array $cleaning = null;

    public function title(): string
    {
        return (string) __('hata::security.sign_ups.title');
    }

    public function navigationIcon(): string
    {
        return 'user-plus';
    }

    public function navigationSort(): int
    {
        return 40;
    }

    public function cluster(): string
    {
        return SecurityCluster::class;
    }

    public function slug(): string
    {
        return 'sign-ups';
    }

    public function permission(): string
    {
        return 'security.view';
    }

    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user')->when($this->address !== null, fn (Builder $query) => $query->where('ip', $this->address));
    }

    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function table(): array
    {
        return [
            ViewColumn::make('user_id')->view('hata::partials.admin.security.sign-up-cell')->label('hata::security.sign_ups.email'),
            TextColumn::make('must_confirm')
                ->label('hata::security.sign_ups.state')
                ->formatStateUsing(fn (mixed $state, Model $record): string => $record instanceof SignUp ? (string) __('hata::security.sign_ups.states.'.$record->state()) : '')
                ->visibleFrom('md'),
            TextColumn::make('ip')->label('hata::security.events_page.address')->visibleFrom('md'),
            ViewColumn::make('created_at')->view('hata::partials.admin.security.time-cell')->label('hata::security.events_page.when')->sortable()->visibleFrom('md'),
        ];
    }

    public function filters(): array
    {
        return [
            SelectFilter::make('state')
                ->label('hata::security.sign_ups.state')
                ->options(['unconfirmed' => 'hata::security.sign_ups.states.unconfirmed', 'confirmed' => 'hata::security.sign_ups.states.confirmed'])
                ->query(fn (Builder $query, string $value) => $value === 'confirmed' ? $query->whereNotNull('confirmed_at') : $query->whereNull('confirmed_at')->where('must_confirm', true)),
            SelectFilter::make('created_at')
                ->label('hata::security.events_page.when')
                ->options(array_combine(array_keys(self::SPANS), array_map(fn (string $span): string => "hata::security.sign_ups.spans.{$span}", array_keys(self::SPANS))))
                ->query(fn (Builder $query, string $value) => $query->where('created_at', '>=', now()->subHours(self::SPANS[$value]))),
        ];
    }

    public function isFiltered(): bool
    {
        return $this->address !== null || parent::isFiltered();
    }

    public function clearFilters(): void
    {
        $this->address = null;
        parent::clearFilters();
    }

    public function recordActions(): array
    {
        return [
            BlockAddress::make(fn (Model $record): ?string => $record->getAttribute('ip')),
            Action::make('onlyFrom')
                ->label('hata::security.sign_ups.only_from')
                ->icon('funnel')
                ->visible(fn (Model $record): bool => $record->getAttribute('ip') !== null && $this->address === null)
                ->action(function (Model $record): void {
                    $this->address = $record->getAttribute('ip');
                    $this->resetPage();
                }),
        ];
    }

    public function toolbarActions(): array
    {
        return [
            Action::make('allAddresses')
                ->label(fn (): string => (string) __('hata::security.sign_ups.all_addresses', ['address' => $this->address]))
                ->icon('x-mark')
                ->visible(fn (): bool => $this->address !== null)
                ->action(function (): void {
                    $this->address = null;
                    $this->resetPage();
                }),
            Action::make('cleanUp')
                ->label('hata::security.sign_ups.clean_up.action')
                ->icon('trash')
                ->color('danger')
                ->button()
                ->outlined()
                ->authorize('security.manage')
                ->visible(fn (): bool => $this->cleaning === null && $this->toCleanUp($this->span(), $this->address)->exists())
                ->requiresConfirmation()
                ->modalHeading('hata::security.sign_ups.clean_up.heading')
                ->modalDescription(fn (): string => trans_choice('hata::security.sign_ups.clean_up.question', $this->toCleanUp($this->span(), $this->address)->count()).' '.__('hata::security.sign_ups.clean_up.spares').(app(MailPause::class)->isOn() ? ' '.__('hata::security.sign_ups.clean_up.paused') : ''))
                ->modalSubmitActionLabel('hata::security.sign_ups.clean_up.action')
                ->action(function (): void {
                    $since = $this->span();
                    $accounts = $this->toCleanUp($since, $this->address);
                    $this->cleaning = ['since' => $since, 'address' => $this->address, 'last' => (int) $accounts->clone()->max('id'), 'after' => 0, 'total' => $accounts->count(), 'deleted' => 0, 'spared' => 0];
                }),
        ];
    }

    /**
     * The next step of the clean-up, asked for by the browser while one is under way.
     */
    public function cleanUpNext(): void
    {
        Gate::authorize('security.manage');

        if ($this->cleaning === null) {
            return;
        }

        $accounts = app(UnconfirmedAccounts::class);
        $end = now()->addSeconds(self::STEP_SECONDS);
        $deleted = 0;

        do {
            $signUp = $this->toCleanUp($this->cleaning['since'], $this->cleaning['address'])
                ->where('id', '>', $this->cleaning['after'])->where('id', '<=', $this->cleaning['last'])
                ->orderBy('id')->first();

            if ($signUp === null) {
                break;
            }

            $this->cleaning['after'] = $signUp->id;

            if (self::delete($accounts, $signUp)) {
                $deleted++;
            } else {
                $this->cleaning['spared']++;
            }
        } while (now() < $end);

        $this->cleaning['deleted'] += $deleted;

        if ($deleted > 0) {
            // a step, not the whole: the tab may be closed before the last one
            app(SecurityLog::class)->add(SecurityEventType::AccountsDeleted, Auth::user(), ['count' => $deleted]);
        }

        if ($signUp === null) {
            $this->finish($this->cleaning['deleted'], $this->cleaning['spared']);
        }
    }

    public function emptyStateHeading(): string
    {
        return 'hata::security.sign_ups.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::security.sign_ups.empty.text';
    }

    public function emptyStateIcon(): string
    {
        return 'user-plus';
    }

    public function render(): View
    {
        return view('hata::admin.security.sign-ups');
    }

    private function finish(int $deleted, int $spared): void
    {
        $this->cleaning = null;
        $this->forgetList();

        Notification::make()
            ->title(trans_choice('hata::security.sign_ups.clean_up.deleted', $deleted))
            ->body($spared === 0 ? null : trans_choice('hata::security.sign_ups.clean_up.spared', $spared))
            ->success()
            ->send();
    }

    /**
     * An account that a record refuses to let go stays, as one that something hangs on does.
     */
    private static function delete(UnconfirmedAccounts $accounts, SignUp $signUp): bool
    {
        try {
            return $accounts->delete($signUp);
        } catch (ProtectedActionException) {
            return false;
        }
    }

    /**
     * @return Builder<SignUp>
     */
    private function toCleanUp(?int $since, ?string $address): Builder
    {
        return app(UnconfirmedAccounts::class)->query()
            ->when($since !== null, fn (Builder $query) => $query->where('created_at', '>=', Carbon::createFromTimestamp((int) $since)))
            ->when($address !== null, fn (Builder $query) => $query->where('ip', $address));
    }

    /**
     * Where the time the list shows begins.
     */
    private function span(): ?int
    {
        $hours = self::SPANS[$this->filters['created_at'] ?? ''] ?? null;

        return $hours === null ? null : now()->subHours($hours)->getTimestamp();
    }
}
