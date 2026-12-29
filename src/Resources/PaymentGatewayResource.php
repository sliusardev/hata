<?php

namespace Hata\Resources;

use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Actions\DeleteAction;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Models\PaymentGateway;
use Hata\Notifications\Notification;
use Hata\Payments\ChecksSettings;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentProvider;
use Hata\Payments\PaymentProviders;
use Hata\Payments\PaymentsOffWidget;
use Hata\Payments\ReceivesNotices;
use Hata\Payments\TakesReceiptLines;
use Hata\Payments\TestProvider;
use Hata\Support\Settings\SecretFields;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The connections to payment services: Hata's own (core) resource, at `<admin>/payment-gateways`, with the permissions
 * `payment-gateways.*`. "Add gateway" offers each registered service (`Hata::payments()`), so a plugin's appears by
 * itself, and its settings are the service's own `schema()`, in a slide-over: there are no form pages. A `password()`
 * field is never sent to the browser, and one left empty keeps what is stored.
 *
 * The list costs a fixed number of queries: the page with its count of payments, and the page's count.
 */
class PaymentGatewayResource extends Resource
{
    /**
     * The dialog's own fields, beside the service's.
     */
    private const string NAME = 'gateway_name';

    private const string ACTIVE = 'gateway_is_active';

    private const string TEST = 'gateway_test_mode';

    private const array OWN = [self::NAME => true, self::ACTIVE => true, self::TEST => true];

    public static string $model = PaymentGateway::class;

    public function kind(): ResourceKind
    {
        return ResourceKind::Core;
    }

    final public function key(): string
    {
        return 'payment-gateways';
    }

    public function modelLabel(): string
    {
        return (string) __('hata::payments.gateways.label');
    }

    public function pluralModelLabel(): string
    {
        return (string) __('hata::payments.gateways.title');
    }

    public function navigationIcon(): string
    {
        return 'credit-card';
    }

    public function navigationGroup(): string
    {
        return 'payments';
    }

    public function navigationSort(): int
    {
        return 20;
    }

    public function recordTitleAttribute(): string
    {
        return 'name';
    }

    public function defaultSort(): array
    {
        return ['name', 'asc'];
    }

    public function getPages(): array
    {
        return ['create' => false, 'edit' => false];
    }

    public function emptyStateHeading(): string
    {
        return 'hata::payments.gateways.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::payments.gateways.empty.text';
    }

    public function form(): array
    {
        return [];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->label('hata::payments.gateways.columns.name')->sortable(),
            TextColumn::make('type')->label('hata::payments.gateways.columns.type')->formatStateUsing(fn (string $state): string => app(PaymentProviders::class)->label($state))->sortable()->visibleFrom('md'),
            ViewColumn::make('state')->view('hata::partials.admin.payments.gateway-state-cell')->label('hata::payments.gateways.columns.state'),
            TextColumn::make('payments_count')->counts('payments')->label('hata::payments.gateways.columns.payments')->sortable()->visibleFrom('md'),
        ];
    }

    public function getHeaderActions(string $page): array
    {
        return $page === 'index'
            ? [ActionGroup::make(array_map($this->addAction(...), app(PaymentProviders::class)->types()))->label('hata::payments.gateways.add')->icon('plus')->color('primary')->button()]
            : [];
    }

    public function recordActions(): array
    {
        $mayEdit = fn (PaymentGateway $record, HataUser $user): bool => $this->allows('edit', $user, $record);

        return [
            // the resource's own is a link to its edit page, and Delete stands last
            'edit' => false,
            'delete' => false,
            Action::make('edit')
                ->label('hata::actions.edit')
                ->icon('pencil-square')
                ->iconButton()
                ->visible(fn (?PaymentGateway $record): bool => $record !== null && self::providerOf($record->type) !== null)
                ->authorize($mayEdit)
                ->slideOver()
                ->modalHeading(fn (PaymentGateway $record): string => $record->name)
                ->modalSubmitActionLabel('hata::common.actions.save')
                ->schema(fn (PaymentGateway $record): array => $this->schemaOf($record->type, $record))
                ->fillForm(fn (PaymentGateway $record): array => [...self::settingsOf($record) ?? [], self::NAME => $record->name, self::ACTIVE => $record->is_active, self::TEST => $record->test_mode])
                ->action(function (PaymentGateway $record, array $data): string {
                    $record->fill(self::ownOf($data))->mergeSettings(array_diff_key($data, self::OWN))->save();

                    return (string) __('hata::payments.gateways.saved');
                }),
            Action::make('check')
                ->label('hata::payments.gateways.check')
                ->icon('signal')
                ->visible(fn (?PaymentGateway $record): bool => $record !== null && self::providerOf($record->type) instanceof ChecksSettings)
                ->authorize($mayEdit)
                ->action(fn (PaymentGateway $record) => self::check($record)),
            DeleteAction::make()->modalDescription(fn (PaymentGateway $record, HataUser $user): string => $this->deletionDenial($record, $user) ?? (string) __('hata::payments.gateways.delete_confirm', ['name' => $record->name])),
        ];
    }

    /**
     * One at a time: one with payments is refused, and the dialog says so.
     */
    public function bulkActions(): array
    {
        return ['delete' => false];
    }

    /**
     * The history of the money needs its gateway.
     */
    public function deletionDenial(Model $record, HataUser $user): ?string
    {
        return $record instanceof PaymentGateway && $record->payments()->exists()
            ? (string) __('hata::payments.errors.gateway_has_payments')
            : null;
    }

    private function addAction(string $type): Action
    {
        $label = fn (): string => app(PaymentProviders::class)->label($type);

        return Action::make('add'.Str::studly((string) preg_replace('/[^A-Za-z0-9]+/', ' ', $type)))
            ->label($label)
            ->authorize(fn (HataUser $user): bool => $this->allows('create', $user))
            ->slideOver()
            ->modalHeading(fn (): string => (string) __('hata::payments.gateways.add_type', ['provider' => $label()]))
            ->modalSubmitActionLabel('hata::common.actions.save')
            ->schema(fn (): array => $this->schemaOf($type))
            ->action(function (array $data) use ($type): string {
                PaymentGateway::query()->create([...self::ownOf($data), 'type' => $type, 'settings' => array_diff_key($data, self::OWN)]);

                return (string) __(self::providerOf($type) instanceof ChecksSettings ? 'hata::payments.gateways.added_check' : 'hata::payments.gateways.saved');
            });
    }

    /**
     * The dialog's fields: the name, the service's own, the switches, and the address of the notices once there is one.
     *
     * @return array<mixed>
     */
    private function schemaOf(string $type, ?PaymentGateway $gateway = null): array
    {
        $provider = self::providerOf($type);
        $fields = $provider?->schema() ?? [];
        $stored = $gateway === null ? [] : self::settingsOf($gateway);

        // a kept secret need not be typed again
        foreach (SecretFields::in($fields) as $field) {
            if (filled($stored[$field->name] ?? null)) {
                $field->required(false)->placeholder('hata::payments.gateways.secret_kept');
            }
        }

        return [
            ...($stored === null ? [Placeholder::make('gateway_unreadable')->content('hata::payments.gateways.unreadable_help')] : []),
            TextInput::make(self::NAME)->label('hata::payments.gateways.name')->helperText('hata::payments.gateways.name_hint')->required(),
            ...$fields,
            ...($provider instanceof TakesReceiptLines ? [Toggle::make(PaymentGateway::SEND_LINES)->label('hata::payments.gateways.send_lines')->helperText('hata::payments.gateways.send_lines_hint')] : []),
            Toggle::make(self::TEST)->label('hata::payments.gateways.test_mode')->helperText('hata::payments.gateways.test_mode_hint')->default($type === TestProvider::type()),
            Toggle::make(self::ACTIVE)->label('hata::payments.gateways.is_active')->helperText('hata::payments.gateways.is_active_hint')->default(true),
            ...($gateway !== null && $provider instanceof ReceivesNotices ? [Placeholder::make('gateway_notices')->label('hata::payments.gateways.notices')->blade('hata::partials.admin.payments.gateway-notices')] : []),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: mixed, is_active: bool, test_mode: bool}
     */
    private static function ownOf(array $data): array
    {
        return ['name' => $data[self::NAME], 'is_active' => (bool) ($data[self::ACTIVE] ?? true), 'test_mode' => (bool) ($data[self::TEST] ?? false)];
    }

    /**
     * Tries the keys and says how it went, in a toast.
     */
    private static function check(PaymentGateway $gateway): void
    {
        $provider = self::providerOf($gateway->type);

        if (! $provider instanceof ChecksSettings) {
            return;
        }

        try {
            $provider->check($gateway->providerSettings());
            Notification::make()->title((string) __('hata::payments.gateways.check_passed'))->success()->send();
        } catch (Throwable $exception) {
            $failure = match (true) {
                $exception instanceof PaymentFailed => $exception,
                $exception instanceof DecryptException => PaymentFailed::because('settings_unreadable'),
                default => PaymentFailed::because('check_unanswered'),
            };

            if (! $exception instanceof PaymentFailed && ! $exception instanceof DecryptException) {
                // never its text, which may hold a key
                Log::warning('A payment gateway could not be checked.', ['gateway' => $gateway->id, 'exception' => $exception::class]);
            }

            Notification::make()
                ->title((string) __('hata::payments.gateways.check_failed'))
                ->body($failure->unanswered ? (string) __('hata::payments.errors.check_unanswered') : $failure->text())
                ->danger()
                ->send();
        }
    }

    private static function providerOf(string $type): ?PaymentProvider
    {
        return app(PaymentProviders::class)->provider($type);
    }

    /**
     * @return array<string, mixed>|null null when they were stored under another `APP_KEY`
     */
    private static function settingsOf(PaymentGateway $gateway): ?array
    {
        try {
            return $gateway->readSettings();
        } catch (DecryptException) {
            return null;
        }
    }

    public function getHeaderWidgets(): array
    {
        return PaymentsOffWidget::whileOff();
    }
}
