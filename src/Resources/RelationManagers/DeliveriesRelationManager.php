<?php

namespace Hata\Resources\RelationManagers;

use Hata\Actions\Action;
use Hata\Channels\Channels;
use Hata\Channels\Deliverer;
use Hata\Contracts\HataUser;
use Hata\Enums\DeliveryStatus;
use Hata\Enums\MessageStatus;
use Hata\Models\ChannelDelivery;
use Hata\Models\InboxMessage;
use Hata\Notifications\Notification;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Illuminate\Support\Facades\Gate;

/**
 * Where a message of a public form, or what was written about any record with `HasDeliveries`, went, under it: each channel's name, type and target with the result, and "Send again".
 * It reads the deliveries alone, never a channel's settings, which are not for who may only view messages.
 */
class DeliveriesRelationManager extends RelationManager
{
    protected static string $relationship = 'deliveries';

    protected static ?string $title = 'hata::inbox.deliveries.title';

    protected static ?string $icon = 'paper-airplane';

    protected static bool $automaticActions = false;

    public function table(): array
    {
        return [
            // a customer's letter goes through no channel
            TextColumn::make('channel_name')->label('hata::inbox.deliveries.columns.channel')->formatStateUsing(fn (?string $state): string => $state ?? (string) __('hata::inbox.deliveries.customer')),
            TextColumn::make('type')->label('hata::inbox.deliveries.columns.type')->formatStateUsing(fn (string $state): string => app(Channels::class)->label($state))->visibleFrom('md'),
            TextColumn::make('target')->label('hata::inbox.deliveries.columns.target')->visibleFrom('md'),
            ViewColumn::make('status')->view('hata::partials.admin.inbox.delivery-status-cell')->label('hata::inbox.deliveries.columns.status'),
        ];
    }

    public function defaultSort(): array
    {
        return ['id', 'asc'];
    }

    public function emptyStateHeading(): string
    {
        return 'hata::inbox.deliveries.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        $record = $this->ownerRecord();

        // only a public form's message has a form to speak of
        return match (true) {
            ! $record instanceof InboxMessage => 'hata::inbox.deliveries.empty.record',
            $record->status === MessageStatus::Spam => 'hata::inbox.deliveries.empty.spam',
            default => 'hata::inbox.deliveries.empty.text',
        };
    }

    public function recordActions(): array
    {
        return [
            Action::make('sendAgain')
                ->label('hata::inbox.deliveries.send_again')
                ->icon('arrow-path')
                ->button()
                ->visible(fn (?ChannelDelivery $record): bool => $record !== null
                    && ($record->status === DeliveryStatus::Failed || ($record->status === DeliveryStatus::Pending && ($record->error !== null || $record->next_attempt_at?->lessThanOrEqualTo(now())))))
                ->authorize(fn (HataUser $user): bool => $this->maySendAgain($user))
                ->action(function (ChannelDelivery $record): void {
                    app(Deliverer::class)->again($record);
                    $record->refresh();

                    $record->status === DeliveryStatus::Sent
                        ? Notification::make()->title((string) __('hata::inbox.deliveries.sent'))->success()->send()
                        : Notification::make()->title((string) __('hata::inbox.deliveries.not_sent'))->body($record->errorText())->danger()->send();
                }),
        ];
    }

    private function maySendAgain(HataUser $user): bool
    {
        $resource = $this->owner();
        $permission = $resource->sendAgainPermission();

        return $permission === null
            ? $this->mayOnParent('edit', $user)
            : Gate::forUser($user)->allows($permission) && $resource->allows('view', $user, $this->ownerRecord());
    }
}
