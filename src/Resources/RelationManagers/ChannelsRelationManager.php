<?php

namespace Hata\Resources\RelationManagers;

use Hata\Actions\Action;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Toggle;
use Hata\Inbox\Channels\Channels;
use Hata\Inbox\Deliverer;
use Hata\Inbox\DeliveryFailed;
use Hata\Models\InboxChannel;
use Hata\Models\InboxForm;
use Hata\Notifications\Notification;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * The ways a public form's messages go on, under the form: a button to add each registered kind (`Hata::channels()`), so
 * a plugin's appears by itself, and for each channel its settings, "Send a test" and Delete. The settings are the
 * channel's own `schema()`; a `password()` field of it is never sent to the browser, and one left empty keeps what is
 * stored. Everything that changes or sends needs `edit` on the form.
 */
class ChannelsRelationManager extends RelationManager
{
    /**
     * The switch's name in the dialog, beside the channel's own fields.
     */
    private const string ACTIVE = 'channel_is_active';

    protected static string $relationship = 'channels';

    protected static ?string $title = 'hata::inbox.channels.title';

    protected static ?string $icon = 'paper-airplane';

    public function table(): array
    {
        return [
            TextColumn::make('type')->label('hata::inbox.channels.columns.type')->formatStateUsing(fn (string $state): string => app(Channels::class)->label($state)),
            TextColumn::make('target')->label('hata::inbox.channels.columns.target')->formatStateUsing(fn (mixed $state, Model $record): ?string => $record instanceof InboxChannel ? $this->targetOf($record) : null),
            IconColumn::make('is_active')->boolean()->label('hata::inbox.channels.columns.is_active'),
        ];
    }

    public function defaultSort(): array
    {
        return ['id', 'asc'];
    }

    public function emptyStateHeading(): string
    {
        return 'hata::inbox.channels.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::inbox.channels.empty.text';
    }

    public function listRecordTitle(Model $record): string
    {
        return $record instanceof InboxChannel ? app(Channels::class)->label($record->type) : parent::listRecordTitle($record);
    }

    public function getHeaderActions(): array
    {
        return array_map($this->addAction(...), array_column(app(Channels::class)->all(), 'key'));
    }

    public function recordActions(): array
    {
        $may = fn (HataUser $user): bool => $this->mayOnParent('edit', $user);
        $known = fn (?InboxChannel $record): bool => $record !== null && app(Channels::class)->channel($record->type) !== null;

        return [
            Action::make('edit')
                ->label('hata::actions.edit')
                ->icon('pencil-square')
                ->visible($known)
                ->authorize($may)
                ->slideOver()
                ->modalHeading(fn (InboxChannel $record): string => $this->listRecordTitle($record))
                ->modalSubmitActionLabel('hata::common.actions.save')
                ->schema(fn (InboxChannel $record): array => $this->schemaOf($record->type, unreadable: self::settingsOf($record) === null))
                ->fillForm(fn (InboxChannel $record): array => [...self::settingsOf($record) ?? [], self::ACTIVE => $record->is_active])
                ->action(function (InboxChannel $record, array $data): string {
                    $record->mergeSettings(array_diff_key($data, [self::ACTIVE => true]));
                    $record->is_active = (bool) ($data[self::ACTIVE] ?? true);
                    $record->save();

                    return (string) __('hata::inbox.channels.saved');
                }),
            Action::make('sendTest')
                ->label('hata::inbox.channels.send_test')
                ->icon('paper-airplane')
                ->visible($known)
                ->authorize($may)
                ->action(function (InboxChannel $record): void {
                    try {
                        app(Deliverer::class)->test($record);
                        Notification::make()->title((string) __('hata::inbox.channels.test_sent'))->success()->send();
                    } catch (DeliveryFailed $failure) {
                        Notification::make()->title((string) __('hata::inbox.channels.test_failed'))->body($failure->text())->danger()->send();
                    }
                }),
        ];
    }

    private function addAction(string $type): Action
    {
        $own = "hata::inbox.channels.{$type}.add";

        return Action::make('add'.Str::studly((string) preg_replace('/[^A-Za-z0-9]+/', ' ', $type)))
            ->label(Lang::has($own) ? $own : (string) __('hata::inbox.channels.add', ['channel' => app(Channels::class)->label($type)]))
            ->icon('plus')
            ->authorize(fn (HataUser $user): bool => $this->mayOnParent('edit', $user))
            ->slideOver()
            ->modalSubmitActionLabel('hata::common.actions.save')
            ->schema(fn (): array => $this->schemaOf($type))
            ->action(function (InboxForm $record, array $data) use ($type): string {
                $record->channels()->create([
                    'type' => $type,
                    'is_active' => (bool) ($data[self::ACTIVE] ?? true),
                    'settings' => array_diff_key($data, [self::ACTIVE => true]),
                ]);
                // the count beside the heading is the page's
                $this->dispatch('hata-relations-changed');

                return (string) __('hata::inbox.channels.added');
            });
    }

    /**
     * @return array<mixed>
     */
    private function schemaOf(string $type, bool $unreadable = false): array
    {
        return [
            ...($unreadable ? [Placeholder::make('channel_unreadable')->content('hata::inbox.channels.unreadable_help')] : []),
            ...app(Channels::class)->channel($type)?->schema() ?? [],
            Toggle::make(self::ACTIVE)->label('hata::inbox.channels.is_active')->default(true),
        ];
    }

    private function targetOf(InboxChannel $channel): ?string
    {
        $settings = self::settingsOf($channel);

        return $settings === null
            ? (string) __('hata::inbox.channels.unreadable')
            : rescue(fn (): ?string => app(Channels::class)->channel($channel->type)?->target($settings), report: false);
    }

    /**
     * @return array<string, mixed>|null null when they were stored under another `APP_KEY`
     */
    private static function settingsOf(InboxChannel $channel): ?array
    {
        try {
            return $channel->readSettings();
        } catch (DecryptException) {
            return null;
        }
    }
}
