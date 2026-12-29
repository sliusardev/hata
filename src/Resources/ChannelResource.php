<?php

namespace Hata\Resources;

use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Actions\DeleteAction;
use Hata\Channels\Channels;
use Hata\Channels\Deliverer;
use Hata\Channels\DeliveryFailed;
use Hata\Channels\SendsToPeople;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Inbox\Widgets\FormsOffWidget;
use Hata\Models\ChannelConnection;
use Hata\Notifications\Notification;
use Hata\Support\Settings\SecretFields;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * The connections messages leave the site through: Hata's own (core) resource, at `<admin>/channels`, with
 * the permissions `channels.*`: whoever has something to tell picks them by name. "Add channel" offers each registered type
 * (`Hata::channels()`), so a plugin's appears by itself, and its settings are the type's own `schema()`, in a
 * slide-over: there are no form pages. A `password()` field is never sent to the browser, and one left empty keeps what
 * is stored.
 *
 * The list costs a fixed number of queries: the page with its count of forms, and the page's count.
 */
class ChannelResource extends Resource
{
    /**
     * The dialog's own fields, beside the type's.
     */
    private const string NAME = 'channel_name';

    private const string ACTIVE = 'channel_is_active';

    private const array OWN = [self::NAME => true, self::ACTIVE => true];

    public static string $model = ChannelConnection::class;

    public function kind(): ResourceKind
    {
        return ResourceKind::Core;
    }

    final public function key(): string
    {
        return 'channels';
    }

    public function modelLabel(): string
    {
        return (string) __('hata::inbox.channels.label');
    }

    public function pluralModelLabel(): string
    {
        return (string) __('hata::inbox.channels.title');
    }

    public function navigationIcon(): string
    {
        return 'paper-airplane';
    }

    public function navigationGroup(): string
    {
        return 'messaging';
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
        return 'hata::inbox.channels.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::inbox.channels.empty.text';
    }

    public function form(): array
    {
        return [];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->label('hata::inbox.channels.columns.name')->sortable(),
            TextColumn::make('type')->label('hata::inbox.channels.columns.type')->formatStateUsing(fn (string $state): string => app(Channels::class)->label($state))->sortable(),
            TextColumn::make('target')->label('hata::inbox.channels.columns.target')->formatStateUsing(fn (mixed $state, Model $record): ?string => $record instanceof ChannelConnection ? self::targetOf($record) : null)->visibleFrom('md'),
            IconColumn::make('is_active')->boolean()->label('hata::inbox.channels.columns.is_active')->visibleFrom('md'),
            TextColumn::make('forms_count')->counts('forms')->label('hata::inbox.channels.columns.forms')->sortable()->visibleFrom('md'),
            TextColumn::make('outgoing_count')->counts('outgoing')->label('hata::inbox.channels.columns.templates')->sortable()->visibleFrom('lg'),
        ];
    }

    public function getHeaderActions(string $page): array
    {
        return $page === 'index'
            ? [ActionGroup::make(array_map($this->addAction(...), app(Channels::class)->types()))->label('hata::inbox.channels.add')->icon('plus')->color('primary')->button()]
            : [];
    }

    public function recordActions(): array
    {
        $known = fn (?ChannelConnection $record): bool => $record !== null && app(Channels::class)->channel($record->type) !== null;
        $mayEdit = fn (ChannelConnection $record, HataUser $user): bool => $this->allows('edit', $user, $record);

        return [
            // the resource's own is a link to its edit page, and Delete stands last
            'edit' => false,
            'delete' => false,
            Action::make('edit')
                ->label('hata::actions.edit')
                ->icon('pencil-square')
                ->iconButton()
                ->visible($known)
                ->authorize($mayEdit)
                ->slideOver()
                ->modalHeading(fn (ChannelConnection $record): string => $record->name)
                ->modalSubmitActionLabel('hata::common.actions.save')
                ->schema(fn (ChannelConnection $record): array => $this->schemaOf($record->type, $record))
                ->fillForm(fn (ChannelConnection $record): array => [...self::settingsOf($record) ?? [], self::NAME => $record->name, self::ACTIVE => $record->is_active])
                ->action(function (ChannelConnection $record, array $data): string {
                    $record->fill(['name' => $data[self::NAME], 'is_active' => (bool) ($data[self::ACTIVE] ?? true)])
                        ->mergeSettings(array_diff_key($data, self::OWN))
                        ->save();

                    return (string) __('hata::inbox.channels.saved');
                }),
            Action::make('people')
                ->label('hata::inbox.channels.people.action')
                ->icon('users')
                ->button()
                ->visible(fn (?ChannelConnection $record): bool => $record !== null && self::sendsToPeople($record->type))
                ->authorize($mayEdit)
                ->slideOver()
                ->modalHeading(fn (ChannelConnection $record): string => (string) __('hata::inbox.channels.people.heading', ['channel' => $record->name]))
                ->modalSubmitActionLabel('hata::common.actions.save')
                ->schema([
                    Placeholder::make('how')->blade('hata::partials.admin.inbox.channel-people'),
                    CheckboxList::make('people')
                        ->label('hata::inbox.channels.people.label')
                        ->emptyLabel('hata::inbox.channels.people.empty')
                        ->options(fn (ChannelConnection $record): array => array_map(fn (array $person): string => $person['name'], self::peopleOf($record)))
                        ->descriptions(fn (ChannelConnection $record): array => array_filter(array_map(fn (array $person): ?string => $person['about'], self::peopleOf($record))))
                        ->hintAction(Action::make('refresh')->label('hata::inbox.channels.people.refresh')->icon('arrow-path')->action(fn (ChannelConnection $record) => self::findPeople($record))),
                ])
                ->fillForm(function (ChannelConnection $record): array {
                    self::findPeople($record);

                    return ['people' => array_map(strval(...), array_keys(array_filter(self::peopleOf($record), fn (array $person): bool => $person['chosen'])))];
                })
                ->action(function (ChannelConnection $record, array $data): string {
                    $record->refresh()->choosePeople(array_values(array_map(strval(...), $data['people'] ?? [])))->save();

                    return (string) __('hata::inbox.channels.people.saved');
                }),
            Action::make('sendTest')
                ->label('hata::inbox.channels.send_test')
                ->icon('paper-airplane')
                ->visible($known)
                ->authorize($mayEdit)
                ->action(function (ChannelConnection $record): void {
                    try {
                        app(Deliverer::class)->test($record);
                        Notification::make()->title((string) __('hata::inbox.channels.test_sent'))->success()->send();
                    } catch (DeliveryFailed $failure) {
                        Notification::make()->title((string) __('hata::inbox.channels.test_failed'))->body($failure->text())->danger()->send();
                    }
                }),
            DeleteAction::make()->modalDescription(fn (ChannelConnection $record): string => self::whatUses($record)),
        ];
    }

    /**
     * What stops being sent with it: forms and templates.
     */
    private static function whatUses(ChannelConnection $channel): string
    {
        $lines = [];

        foreach (['delete_forms' => $channel->forms()->count(), 'delete_templates' => $channel->outgoing()->count()] as $line => $count) {
            if ($count > 0) {
                $lines[] = trans_choice("hata::inbox.channels.{$line}", $count);
            }
        }

        return implode(' ', [...$lines ?: [(string) __('hata::inbox.channels.delete_unused')], (string) __('hata::inbox.channels.delete_for_good')]);
    }

    /**
     * One at a time: the dialog says what uses it.
     */
    public function bulkActions(): array
    {
        return ['delete' => false];
    }

    private function addAction(string $type): Action
    {
        $label = fn (): string => app(Channels::class)->label($type);

        return Action::make('add'.Str::studly((string) preg_replace('/[^A-Za-z0-9]+/', ' ', $type)))
            ->label($label)
            ->authorize(fn (HataUser $user): bool => $this->allows('create', $user))
            ->slideOver()
            ->modalHeading(fn (): string => (string) __('hata::inbox.channels.add_type', ['channel' => $label()]))
            ->modalSubmitActionLabel('hata::common.actions.save')
            ->schema(fn (): array => $this->schemaOf($type))
            ->action(function (array $data, Component $livewire, HataUser $user) use ($type): string {
                $channel = ChannelConnection::query()->create([
                    'name' => $data[self::NAME],
                    'type' => $type,
                    'is_active' => (bool) ($data[self::ACTIVE] ?? true),
                    'settings' => array_diff_key($data, self::OWN),
                ]);

                if (self::sendsToPeople($type) && $this->allows('edit', $user, $channel)) {
                    // the next step at once: it sends to nobody until they are chosen
                    $livewire->js('$wire.mountAction("people", {}, '.Js::from(['placement' => 'record', 'record' => $channel->id]).')');

                    return (string) __('hata::inbox.channels.saved');
                }

                return (string) __('hata::inbox.channels.added');
            });
    }

    /**
     * The dialog's fields: the name, the type's own, the switch.
     *
     * @return array<mixed>
     */
    private function schemaOf(string $type, ?ChannelConnection $channel = null): array
    {
        $fields = app(Channels::class)->channel($type)?->schema() ?? [];
        $stored = $channel === null ? [] : self::settingsOf($channel);

        // a kept secret need not be typed again
        foreach (SecretFields::in($fields) as $field) {
            if (filled($stored[$field->name] ?? null)) {
                $field->required(false)->placeholder('hata::inbox.channels.secret_kept');
            }
        }

        return [
            ...($stored === null ? [Placeholder::make('channel_unreadable')->content('hata::inbox.channels.unreadable_help')] : []),
            TextInput::make(self::NAME)->label('hata::inbox.channels.name')->helperText('hata::inbox.channels.name_hint')->required(),
            ...$fields,
            Toggle::make(self::ACTIVE)->label('hata::inbox.channels.is_active')->default(true),
        ];
    }

    private static function sendsToPeople(string $type): bool
    {
        return app(Channels::class)->channel($type) instanceof SendsToPeople;
    }

    /**
     * Asks the channel who wrote to it and keeps them; a failure is a toast, the ones known stay.
     */
    private static function findPeople(ChannelConnection $channel): void
    {
        $handler = app(Channels::class)->channel($channel->type);

        try {
            if ($handler instanceof SendsToPeople) {
                $found = $handler->findPeople($channel->readSettings());
                $channel->refresh()->addPeople($found)->save();
            }
        } catch (DeliveryFailed $failure) {
            Notification::make()->title((string) __('hata::inbox.channels.people.failed'))->body($failure->text())->danger()->send();
        } catch (DecryptException) {
            Notification::make()->title((string) __('hata::inbox.channels.unreadable'))->danger()->send();
        }
    }

    /**
     * Read anew: the search beside the list has just changed them.
     *
     * @return array<string, array{name: string, about: string|null, chosen: bool}>
     */
    private static function peopleOf(ChannelConnection $channel): array
    {
        return rescue(fn (): array => ChannelConnection::query()->findOrFail($channel->id)->people(), [], report: false);
    }

    private static function targetOf(ChannelConnection $channel): ?string
    {
        $settings = self::settingsOf($channel);

        return $settings === null
            ? (string) __('hata::inbox.channels.unreadable')
            : rescue(fn (): ?string => app(Channels::class)->channel($channel->type)?->target($settings), report: false);
    }

    /**
     * @return array<string, mixed>|null null when they were stored under another `APP_KEY`
     */
    private static function settingsOf(ChannelConnection $channel): ?array
    {
        try {
            return $channel->readSettings();
        } catch (DecryptException) {
            return null;
        }
    }

    public function getHeaderWidgets(): array
    {
        return FormsOffWidget::whileOff();
    }
}
