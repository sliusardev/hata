<?php

namespace Hata\Resources;

use Closure;
use Hata\Actions\Action;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Radio;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Hata\Notifications\Notification;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\Currency;
use Hata\Payments\HoldsPayments;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentProvider;
use Hata\Payments\PaymentProviders;
use Hata\Payments\PaymentsOffWidget;
use Hata\Payments\PaymentState;
use Hata\Payments\RefundsPayments;
use Hata\Support\Localization\ContentLocales;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Hata\Tables\Filters\SelectFilter;
use Hata\Tables\Tab as ListTab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;

/**
 * The online payments: Hata's own (core) resource, at `<admin>/payments`, with the permissions `payments.view` and
 * `payments.manage` (makes a payment and moves money). Only `Cashier` writes them, so the records are read-only; what a
 * person may do is an action of the card, offered as the payment's state and its service allow.
 *
 * The list costs a fixed number of queries: the page, its count with the tabs', the gateways' names and the filter's. The
 * card: the payment, its gateway, attempts, history, the people in it, and the record it is for.
 */
class PaymentResource extends Resource
{
    /**
     * The most a person may type, in whole units: far above any payment, and exact as a number.
     */
    private const int AMOUNT_MAX = 999_999_999;

    /**
     * The field of "Create payment" that a refusal of `Cashier` is about; the others are the gateway's.
     */
    private const array COMMON_CURRENCIES = ['UAH', 'USD', 'EUR', 'PLN'];

    private const array REFUSED_FIELDS = ['amount' => 'amount', 'currency' => 'currency', 'description' => 'description'];

    public static string $model = Payment::class;

    protected static bool $automaticTabs = false;

    public function kind(): ResourceKind
    {
        return ResourceKind::Core;
    }

    final public function key(): string
    {
        return 'payments';
    }

    final public function readOnly(): bool
    {
        return true;
    }

    /**
     * Money is moved by the card's actions: nothing to say of a form.
     */
    public function getReadOnlyNotice(): ?string
    {
        return null;
    }

    public function modelLabel(): string
    {
        return (string) __('hata::payments.label');
    }

    public function pluralModelLabel(): string
    {
        return (string) __('hata::payments.title');
    }

    public function navigationIcon(): string
    {
        return 'banknotes';
    }

    public function navigationGroup(): string
    {
        return 'payments';
    }

    public function navigationSort(): int
    {
        return 10;
    }

    public function recordTitleAttribute(): string
    {
        return 'description';
    }

    public function getEloquentQuery(): Builder
    {
        // never their keys
        return parent::getEloquentQuery()->with('gateway:id,name,type,is_active');
    }

    public function defaultSort(): array
    {
        return ['id', 'desc'];
    }

    public function getPages(): array
    {
        return ['create' => false];
    }

    public function perPage(): int
    {
        return 25;
    }

    public function emptyStateHeading(): string
    {
        return 'hata::payments.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::payments.empty.text';
    }

    public function table(): array
    {
        return [
            ViewColumn::make('description')->view('hata::partials.admin.payments.description-cell')->label('hata::payments.columns.description'),
            ViewColumn::make('amount')->view('hata::partials.admin.payments.amount-cell')->label('hata::payments.columns.amount')->sortable(),
            ViewColumn::make('state')->view('hata::partials.admin.payments.state-badges')->label('hata::payments.columns.state')->visibleFrom('md'),
            TextColumn::make('gateway.name')->label('hata::payments.columns.gateway')->visibleFrom('lg'),
            ViewColumn::make('created_at')->view('hata::partials.admin.inbox.time-cell')->label('hata::payments.columns.created_at')->sortable()->visibleFrom('md'),
        ];
    }

    public function filters(): array
    {
        return [SelectFilter::make('gateway')->label('hata::payments.columns.gateway')->relationship('gateway', 'name')];
    }

    public function getTabs(): array
    {
        $tab = fn (string $name, PaymentState ...$states): ListTab => ListTab::make("hata::payments.tabs.{$name}")
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('state', $states))
            ->badge();

        return [
            'all' => ListTab::make('hata::payments.tabs.all')->badge(),
            'attention' => ListTab::make('hata::payments.tabs.attention')->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('flag'))->badge()->badgeColor('red'),
            'pending' => $tab('pending', PaymentState::Pending),
            'held' => $tab('held', PaymentState::Held),
            'paid' => $tab('paid', PaymentState::Paid),
            'closed' => $tab('closed', PaymentState::Released, PaymentState::Cancelled),
        ];
    }

    public function form(): array
    {
        return [
            Section::make('hata::payments.sections.payment')->schema([
                Placeholder::make('summary')->blade('hata::partials.admin.payments.summary'),
            ]),
            Section::make('hata::payments.sections.attempts')->description('hata::payments.sections.attempts_hint')->schema([
                Placeholder::make('attempts_list')->blade('hata::partials.admin.payments.attempts'),
            ]),
            Section::make('hata::payments.sections.history')->schema([
                Placeholder::make('history')->blade('hata::partials.admin.payments.history'),
            ]),
            Section::make('hata::payments.sections.details')->aside()->schema([
                Placeholder::make('details')->blade('hata::partials.admin.payments.details'),
            ]),
        ];
    }

    public function getHeaderActions(string $page): array
    {
        return match ($page) {
            'index' => ['create' => false, $this->createAction()],
            'edit' => [$this->captureAction(), $this->releaseAction(), $this->refundAction(), $this->refreshAction(), $this->cancelAction()],
            default => [],
        };
    }

    // ---- A payment made by hand

    private function createAction(): Action
    {
        return Action::make('create')
            ->label('hata::payments.create.action')
            ->icon('plus')
            ->button()
            ->color('primary')
            ->authorize($this->mayManage())
            ->slideOver()
            ->modalHeading('hata::payments.create.action')
            ->modalDescription('hata::payments.create.text')
            ->modalSubmitActionLabel('hata::payments.create.submit')
            ->modalSubmitAction(fn (): bool => $this->usableGateways()->isNotEmpty())
            ->schema(fn (): array => $this->createFields())
            ->action(function (array $data, HataUser $user): RedirectResponse {
                $gateway = $this->usableGateways()->findOrFail((int) $data['gateway']);
                $holds = self::providerOf($gateway) instanceof HoldsPayments;

                try {
                    $payment = app(Cashier::class)->create(
                        $gateway,
                        self::minor($data['amount'], (string) $data['currency']),
                        (string) $data['currency'],
                        (string) $data['description'],
                        // the choice is not shown for one that cannot hold
                        $holds ? PaymentMode::from($data['mode'] ?? PaymentMode::Charge->value) : PaymentMode::Charge,
                        (string) ($data['locale'] ?? app(ContentLocales::class)->defaultCode()),
                        $user,
                    );
                } catch (PaymentFailed $failure) {
                    $reason = substr($failure->getMessage(), strlen('hata::payments.errors.'));

                    throw ValidationException::withMessages([self::REFUSED_FIELDS[$reason] ?? 'gateway' => $failure->text()]);
                }

                Notification::make()->title((string) __('hata::payments.create.done'))->success()->send();

                return redirect($this->getUrl('edit', ['record' => $payment->id]));
            });
    }

    /**
     * @return list<Field>
     */
    private function createFields(): array
    {
        $gateways = $this->usableGateways();

        if ($gateways->isEmpty()) {
            return [Placeholder::make('no_gateway')->content('hata::payments.create.no_gateway')];
        }

        $providers = array_filter($gateways->mapWithKeys(fn (PaymentGateway $gateway): array => [$gateway->id => self::providerOf($gateway)])->all());
        // each that one of them takes: `Cashier` refuses the one the chosen gateway does not
        $currencies = array_filter(
            Currency::names(app()->getLocale()),
            fn (string $code): bool => array_any($providers, fn (PaymentProvider $provider): bool => $provider->supports($code)),
            ARRAY_FILTER_USE_KEY,
        );
        // the ones most often meant stand first, not among a hundred and fifty
        $common = array_combine(self::COMMON_CURRENCIES, array_map(fn (string $code): string => $currencies[$code] ?? '', self::COMMON_CURRENCIES));
        $currencies = [...array_filter($common), ...$currencies];
        $last = Payment::query()->latest('id')->value('currency') ?? self::COMMON_CURRENCIES[0];
        $holding = array_map(strval(...), array_keys(array_filter($providers, fn (PaymentProvider $provider): bool => $provider instanceof HoldsPayments)));
        $languages = [];

        foreach (app(ContentLocales::class)->active() as $language) {
            $languages[$language->code] = $language->native;
        }

        $modes = [];
        $about = [];

        foreach (PaymentMode::cases() as $mode) {
            $modes[$mode->value] = 'hata::payments.modes.'.$mode->value;
            $about[$mode->value] = 'hata::payments.create.modes.'.$mode->value;
        }

        return [
            Select::make('gateway')
                ->label('hata::payments.create.gateway')
                ->options($gateways->mapWithKeys(fn (PaymentGateway $gateway): array => [$gateway->id => $gateway->name.($gateway->test_mode ? ' ('.__('hata::payments.test_mark').')' : '')])->all())
                ->default((string) $gateways->first()->id)
                ->selectablePlaceholder(false)
                ->required(),
            self::amountField('hata::payments.create.amount'),
            Select::make('currency')
                ->label('hata::payments.create.currency')
                ->options($currencies)
                ->default(isset($currencies[$last]) ? $last : (count($currencies) === 1 ? array_key_first($currencies) : null))
                ->required(),
            TextInput::make('description')->label('hata::payments.create.description')->helperText('hata::payments.create.description_hint')->maxLength(255)->required(),
            ...($holding === [] ? [] : [
                Radio::make('mode')
                    ->label('hata::payments.create.mode')
                    ->options($modes)
                    ->descriptions($about)
                    ->default(PaymentMode::Charge->value)
                    ->visibleJs(Js::from($holding).".includes(String(\$get('gateway')))"),
            ]),
            ...(count($languages) < 2 ? [] : [
                Select::make('locale')->label('hata::payments.create.locale')->helperText('hata::payments.create.locale_hint')->options($languages)->default(app(ContentLocales::class)->defaultCode())->selectablePlaceholder(false)->required(),
            ]),
        ];
    }

    /**
     * What a payment may be made through: on, its service installed and, in production, not in test mode.
     *
     * @return Collection<int, PaymentGateway>
     */
    private function usableGateways(): Collection
    {
        return PaymentGateway::query()
            ->where('is_active', true)
            ->when(app()->isProduction(), fn (Builder $query) => $query->where('test_mode', false))
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'is_active', 'test_mode'])
            ->filter(fn (PaymentGateway $gateway): bool => self::providerOf($gateway) !== null)
            ->values();
    }

    // ---- What the card does

    private function captureAction(): Action
    {
        $part = fn (Payment $record): bool => ($provider = self::providerOf($record->gateway)) instanceof HoldsPayments && $provider->capturesPart();

        return Action::make('capture')
            ->label('hata::payments.capture.action')
            ->icon('check')
            ->color('primary')
            ->button()
            ->visible(fn (?Payment $record): bool => $record?->state === PaymentState::Held && self::heldSum($record) > 0)
            ->authorize($this->mayManage())
            ->requiresConfirmation()
            ->modalHeading('hata::payments.capture.action')
            ->modalDescription(fn (Payment $record): string => (string) __($part($record) ? 'hata::payments.capture.text_part' : 'hata::payments.capture.text', ['sum' => self::sum($record, self::heldSum($record))]))
            ->modalSubmitActionLabel('hata::payments.capture.submit')
            ->schema(fn (Payment $record): array => $part($record) ? [self::amountField('hata::payments.capture.amount')] : [])
            ->fillForm(fn (Payment $record): array => ['amount' => Currency::toMajor(self::heldSum($record), $record->currency)])
            ->action(fn (Payment $record, array $data, HataUser $user) => $this->run(
                'capture',
                fn (): Payment => app(Cashier::class)->capture($record, isset($data['amount']) ? self::minor($data['amount'], $record->currency) : null, $user),
            ));
    }

    private function releaseAction(): Action
    {
        return Action::make('release')
            ->label('hata::payments.release.action')
            ->icon('arrow-uturn-left')
            ->visible(fn (?Payment $record): bool => $record !== null && self::heldSum($record) > 0)
            ->authorize($this->mayManage())
            ->requiresConfirmation()
            ->modalHeading('hata::payments.release.action')
            ->modalDescription(fn (Payment $record): string => (string) __('hata::payments.release.text', ['sum' => self::sum($record, self::heldSum($record, last: true))]))
            ->modalSubmitActionLabel('hata::payments.release.submit')
            ->action(fn (Payment $record, HataUser $user) => $this->run('release', fn (): Payment => app(Cashier::class)->release($record, $user)));
    }

    private function refundAction(): Action
    {
        $part = fn (Payment $record): bool => ($provider = self::providerOf($record->gateway)) instanceof RefundsPayments && $provider->refundsPart();

        return Action::make('refund')
            ->label('hata::payments.refund.action')
            ->icon('receipt-refund')
            ->visible(fn (?Payment $record): bool => $record !== null && $record->operation === null && $record->refundable() > 0 && self::providerOf($record->gateway) instanceof RefundsPayments)
            ->authorize($this->mayManage())
            ->requiresConfirmation()
            ->modalHeading('hata::payments.refund.action')
            ->modalIconColor('danger')
            ->modalDescription(fn (Payment $record): string => (string) __($part($record) ? 'hata::payments.refund.text_part' : 'hata::payments.refund.text', ['sum' => self::sum($record, $record->refundable())]))
            ->modalSubmitActionLabel('hata::payments.refund.submit')
            ->schema(fn (Payment $record): array => $part($record) ? [self::amountField('hata::payments.refund.amount')] : [])
            ->fillForm(fn (Payment $record): array => ['amount' => Currency::toMajor($record->refundable(), $record->currency)])
            ->action(fn (Payment $record, array $data, HataUser $user) => $this->run(
                'refund',
                fn (): Payment => app(Cashier::class)->refund($record, isset($data['amount']) ? self::minor($data['amount'], $record->currency) : $record->refundable(), $user),
            ));
    }

    private function refreshAction(): Action
    {
        return Action::make('refresh')
            ->label('hata::payments.refresh.action')
            ->icon('arrow-path')
            ->visible(fn (?Payment $record): bool => $record !== null && self::providerOf($record->gateway) !== null && $record->attempts->isNotEmpty())
            ->authorize($this->mayManage())
            ->action(fn (Payment $record, HataUser $user) => $this->run('refresh', fn (): Payment => app(Cashier::class)->refresh($record, $user)));
    }

    private function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('hata::payments.cancel.action')
            ->icon('x-mark')
            ->visible(fn (?Payment $record): bool => $record?->isOpen() ?? false)
            ->authorize($this->mayManage())
            ->requiresConfirmation()
            ->modalHeading('hata::payments.cancel.action')
            ->modalDescription('hata::payments.cancel.text')
            ->modalSubmitActionLabel('hata::payments.cancel.action')
            ->action(fn (Payment $record, HataUser $user) => $this->run('cancel', fn (): Payment => app(Cashier::class)->cancel($record, $user)));
    }

    /**
     * Does it and says how it went, in a toast: done, asked for and not confirmed yet, or refused. A refusal of the sum
     * stands at its field.
     *
     * @param  Closure(): Payment  $move
     */
    private function run(string $action, Closure $move): void
    {
        try {
            $payment = $move();
        } catch (PaymentFailed $failure) {
            if (in_array($failure->getMessage(), ['hata::payments.errors.amount', 'hata::payments.errors.capture_too_much', 'hata::payments.errors.refund_too_much'], true)) {
                throw ValidationException::withMessages(['amount' => $failure->text()]);
            }

            $failure->unanswered && $action !== 'refresh'
                ? Notification::make()->title((string) __('hata::payments.asked'))->body($failure->text())->warning()->send()
                : Notification::make()->title((string) __("hata::payments.failed.{$action}"))->body($failure->text())->danger()->send();

            return;
        }

        $action !== 'refresh' && $payment->operation !== null
            ? Notification::make()->title((string) __('hata::payments.asked'))->body((string) __('hata::payments.asked_text'))->warning()->send()
            : Notification::make()->title((string) __("hata::payments.done.{$action}"))->success()->send();
    }

    // ---- What they share

    /**
     * @return Closure(HataUser): bool
     */
    private function mayManage(): Closure
    {
        // not `allows()`: it knows only `view` on a read-only resource
        return fn (HataUser $user): bool => $this->can('manage', $user);
    }

    /**
     * What a capture takes or, with `$last`, a release gives back: of two holds `Cashier` takes the first and releases the
     * last. 0 when nothing can be done with it now.
     */
    private static function heldSum(Payment $payment, bool $last = false): int
    {
        if ($payment->operation !== null || ! self::providerOf($payment->gateway) instanceof HoldsPayments) {
            return 0;
        }

        $held = $payment->attempts->sortBy('id')->filter(fn (PaymentAttempt $attempt): bool => $attempt->state === AttemptState::Held);

        return (int) ($last ? $held->last() : $held->first())?->amount;
    }

    private static function providerOf(PaymentGateway $gateway): ?PaymentProvider
    {
        return app(PaymentProviders::class)->provider($gateway->type);
    }

    private static function amountField(string $label): TextInput
    {
        return TextInput::make('amount')->label($label)->numeric()->rules(['max:'.self::AMOUNT_MAX])->required();
    }

    /**
     * @throws ValidationException when it is finer than the currency
     */
    private static function minor(int|float $amount, string $currency): int
    {
        return Currency::toMinor($amount, $currency)
            ?? throw ValidationException::withMessages(['amount' => trans_choice('hata::payments.errors.amount_finer', Currency::decimals($currency))]);
    }

    private static function sum(Payment $payment, int $amount): string
    {
        return Currency::format($amount, $payment->currency, app()->getLocale());
    }

    public function getHeaderWidgets(): array
    {
        return PaymentsOffWidget::whileOff();
    }
}
