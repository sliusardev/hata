<?php

namespace Hata\Resources;

use Closure;
use Hata\Actions\Action;
use Hata\Channels\Channels;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Hata;
use Hata\Models\ChannelConnection;
use Hata\Models\OutgoingSetting;
use Hata\Notifications\Notification;
use Hata\Outbox\Audience;
use Hata\Outbox\Composer;
use Hata\Outbox\Layouts;
use Hata\Outbox\LayoutSelect;
use Hata\Outbox\OutgoingEntry;
use Hata\Outbox\OutgoingMessage;
use Hata\Outbox\Words;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\View;
use Livewire\Component;
use stdClass;

/**
 * The messages the site writes (`Hata::outbox()`): Hata's own (core) resource, at `<admin>/outgoing-messages`, with the
 * permissions `outgoing-messages.view` and `.edit`. A message is declared in code, so none is created or deleted here; its
 * switch, channels, layout and words are.
 */
class OutgoingMessageResource extends Resource
{
    private const array LENGTHS = ['subject' => 200, 'intro' => 5000, 'outro' => 5000, 'short' => 1000];

    public static string $model = OutgoingSetting::class;

    public function kind(): ResourceKind
    {
        return ResourceKind::Core;
    }

    final public function key(): string
    {
        return 'outgoing-messages';
    }

    public function modelLabel(): string
    {
        return (string) __('hata::outbox.label');
    }

    public function pluralModelLabel(): string
    {
        return (string) __('hata::outbox.title');
    }

    public function navigationIcon(): string
    {
        return 'envelope';
    }

    public function navigationGroup(): string
    {
        return 'messaging';
    }

    public function navigationSort(): int
    {
        return 10;
    }

    public function getRecordTitle(Model $record): string
    {
        return self::messageOf($record)?->label() ?? (string) $record->getAttribute('key');
    }

    public function defaultSort(): array
    {
        // within the order of getEloquentQuery()
        return ['key', 'asc'];
    }

    public function getEloquentQuery(): Builder
    {
        OutgoingSetting::sync();
        $keys = self::listedKeys();
        $query = parent::getEloquentQuery()->whereIn('key', $keys)->with('channels');

        // the registry's order, which the database does not know; a handful of messages, a clause each
        foreach ($keys as $key) {
            $query->orderByRaw('case when outgoing_messages.key = ? then 0 else 1 end', [$key]);
        }

        return $query;
    }

    /**
     * The messages the user may see, by their group and then their order.
     *
     * @return list<string>
     */
    private static function listedKeys(): array
    {
        $user = auth()->user();
        $outbox = Hata::outbox();
        $entries = array_filter($outbox->all(), fn (OutgoingEntry $entry): bool => $user instanceof HataUser && $outbox->allows($user, $entry));
        usort($entries, fn (OutgoingEntry $a, OutgoingEntry $b): int => [(string) $outbox->message($a->key)?->group(), $a->order, $a->key] <=> [(string) $outbox->message($b->key)?->group(), $b->order, $b->key]);

        return array_map(fn (OutgoingEntry $entry): string => $entry->key, $entries);
    }

    public function getPages(): array
    {
        return ['create' => false];
    }

    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        // a super-admin passes every Gate check: what has no permission is not there at all
        $entry = $record === null ? null : Hata::outbox()->find((string) $record->getAttribute('key'));

        return in_array($action, ['view', 'edit'], true) && parent::can($action, $user, $record)
            && ($entry === null || Hata::outbox()->allows($user, $entry));
    }

    public function emptyStateHeading(): string
    {
        return 'hata::outbox.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::outbox.empty.text';
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->label('hata::outbox.columns.name')->formatStateUsing(fn (mixed $state, Model $record): string => $this->getRecordTitle($record)),
            TextColumn::make('group')->label('hata::outbox.columns.group')->formatStateUsing(fn (mixed $state, Model $record): ?string => self::messageOf($record)?->group())->visibleFrom('lg'),
            TextColumn::make('audience')->label('hata::outbox.columns.audience')->formatStateUsing(fn (mixed $state, Model $record): ?string => ($message = self::messageOf($record)) === null ? null : (string) __('hata::outbox.audience.'.$message::audience()->value))->visibleFrom('md'),
            ViewColumn::make('channels')->view('hata::partials.admin.outbox.where-cell')->label('hata::outbox.columns.where')->visibleFrom('md'),
            IconColumn::make('is_active')->boolean()->label('hata::outbox.columns.is_active'),
        ];
    }

    public function form(): array
    {
        $team = fn (?Model $record): bool => self::isFor($record, Audience::Team);
        $languages = [];

        // every language there is: the form is declared once, before the site's own choice may be read, and shows the
        // chosen ones alone
        foreach (app(LanguageCatalog::class)->all() as $language) {
            $languages[] = Section::make($language->native)->collapsible()->collapsed()->schema($this->words($language->code, ['subject', 'intro', 'outro'], Audience::Customer));
        }

        return [
            Section::make('hata::outbox.sections.channels')->description('hata::outbox.channels_hint')->schema([
                CheckboxList::make('channels')
                    ->label('hata::outbox.sections.channels')
                    ->label(false)
                    ->relationship('channels', 'name')
                    ->descriptions(fn (): array => ChannelConnection::query()->toBase()->get(['id', 'type', 'is_active'])
                        ->mapWithKeys(fn (stdClass $channel): array => [$channel->id => app(Channels::class)->label($channel->type).($channel->is_active ? '' : ', '.__('hata::inbox.forms.channel_off'))])
                        ->all())
                    ->visible(fn (?Model $record): bool => self::isFor($record, Audience::Team) && ChannelConnection::query()->exists()),
                Placeholder::make('channels_link')->blade('hata::partials.admin.inbox.form-channels')->visible($team),
            ]),
            Section::make('hata::outbox.sections.email')->schema([
                LayoutSelect::make('layout')
                    ->label('hata::outbox.fields.layout')
                    ->helperText('hata::outbox.hints.layout')
                    ->selectablePlaceholder(false)
                    ->required()
                    ->formatStateUsing(fn (mixed $state, ?Model $record): string => filled($state) ? (string) $state : self::defaultLayout($record))
                    ->dehydrateStateUsing(fn (mixed $state, ?Model $record): ?string => $state === self::defaultLayout($record) ? null : (string) $state),
                Placeholder::make('placeholders')->blade('hata::partials.admin.outbox.placeholders'),
                ...$this->words(Composer::TEAM, ['subject', 'intro', 'outro'], Audience::Team),
            ]),
            ...$languages,
            Section::make('hata::outbox.sections.messengers')->description('hata::outbox.messengers_hint')->schema(
                $this->words(Composer::TEAM, ['short'], Audience::Team),
            ),
            Section::make('hata::outbox.sections.state')->aside()->schema([
                Placeholder::make('about')->blade('hata::partials.admin.outbox.about'),
                Toggle::make('is_active')->label('hata::outbox.fields.is_active')->helperText('hata::outbox.hints.is_active'),
            ]),
        ];
    }

    public function recordActions(): array
    {
        return ['delete' => false];
    }

    public function bulkActions(): array
    {
        return ['delete' => false];
    }

    public function getHeaderActions(string $page): array
    {
        if ($page !== 'edit') {
            return [];
        }

        $mayEdit = fn (OutgoingSetting $record, HataUser $user): bool => $this->allows('edit', $user, $record);

        return [
            'delete' => false,
            Action::make('preview')
                ->label('hata::outbox.actions.preview')
                ->icon('eye')
                ->slideOver()
                ->modalWidth('3xl')
                ->modalHeading(fn (): string => (string) __('hata::outbox.actions.preview'))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('hata::common.actions.close')
                ->modalContent(fn (OutgoingSetting $record, Component $livewire) => View::make('hata::partials.admin.outbox.preview', ['letters' => self::preview($record, $livewire)])),
            Action::make('sendTest')
                ->label('hata::outbox.actions.send_test')
                ->icon('paper-airplane')
                ->authorize($mayEdit)
                ->action(fn (OutgoingSetting $record, Component $livewire, HataUser $user) => self::sendTest($record, $livewire, $user)),
            Action::make('defaultWords')
                ->label('hata::outbox.actions.default_words')
                ->icon('arrow-path')
                ->inMenu()
                ->authorize($mayEdit)
                ->action(function (OutgoingSetting $record, Component $livewire): void {
                    $message = self::messageOf($record);

                    foreach ($message === null ? [] : self::sets($message) as $set => $locale) {
                        foreach ($message->defaults($locale) as $field => $text) {
                            data_set($livewire, "data.texts.{$set}.{$field}", $text);
                        }
                    }
                }),
        ];
    }

    /**
     * The fields of one set of words: the team's, or a language of the customer's.
     *
     * @param  list<string>  $names
     * @return list<TextInput|Textarea>
     */
    private function words(string $set, array $names, Audience $audience): array
    {
        $fields = [];

        foreach ($names as $name) {
            $default = function (?Model $record) use ($set, $name): string {
                $message = self::messageOf($record);

                return $message === null ? '' : self::normalised($message->defaults($set === Composer::TEAM ? app(ContentLocales::class)->interfaceDefault() : $set)[$name]);
            };
            $field = in_array($name, ['intro', 'outro'], true) ? Textarea::make("texts.{$set}.{$name}")->rows(3) : ($name === 'short' ? Textarea::make("texts.{$set}.{$name}")->rows(3) : TextInput::make("texts.{$set}.{$name}"));

            $fields[] = $field
                ->label("hata::outbox.fields.{$name}")
                ->maxLength(self::LENGTHS[$name])
                ->rules(fn (?Model $record): array => [self::placeholderRule($record)])
                ->visible(fn (?Model $record): bool => self::isFor($record, $audience) && ($set === Composer::TEAM || app(ContentLocales::class)->has($set)))
                // the default is shown and not stored, so a new default of the code reaches who has not changed it
                ->formatStateUsing(fn (mixed $state, ?Model $record): string => filled($state) ? (string) $state : $default($record))
                ->dehydrateStateUsing(fn (mixed $state, ?Model $record): ?string => self::normalised((string) $state) === $default($record) || blank($state) ? null : (string) $state);
        }

        return $fields;
    }

    private static function placeholderRule(?Model $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $message = self::messageOf($record);
            $unknown = $message === null || ! is_string($value) ? [] : Words::unknown($value, $message->placeholders());

            if ($unknown !== []) {
                $fail((string) __('hata::outbox.errors.placeholders', ['names' => implode(', ', array_map(fn (string $name): string => '{'.$name.'}', $unknown))]));
            }
        };
    }

    private static function normalised(string $text): string
    {
        return trim(str_replace("\r\n", "\n", $text));
    }

    private static function messageOf(?Model $record): ?OutgoingMessage
    {
        return $record === null ? null : Hata::outbox()->message((string) $record->getAttribute('key'));
    }

    private static function isFor(?Model $record, Audience $audience): bool
    {
        $message = self::messageOf($record);

        return $message !== null && $message::audience() === $audience;
    }

    private static function defaultLayout(?Model $record): string
    {
        $message = self::messageOf($record);

        return $message === null ? '' : (Hata::outbox()->find($message::key())->defaultLayout ?? (string) array_key_first($message->layouts()));
    }

    /**
     * The sets of words a message has: where each is kept => its language.
     *
     * @return array<string, string>
     */
    private static function sets(OutgoingMessage $message): array
    {
        if ($message::audience() === Audience::Team) {
            return [Composer::TEAM => app(ContentLocales::class)->interfaceDefault()];
        }

        $codes = app(ContentLocales::class)->codes();

        return array_combine($codes, $codes);
    }

    /**
     * The setting as it is on the screen, saved or not. What the browser sends is taken only where it is a text.
     */
    private static function typed(OutgoingSetting $record, Component $livewire): OutgoingSetting
    {
        $layout = data_get($livewire, 'data.layout');
        $texts = [];
        $message = self::messageOf($record);

        foreach ($message === null ? [] : self::sets($message) as $set => $locale) {
            foreach (array_keys(self::LENGTHS) as $name) {
                $text = data_get($livewire, "data.texts.{$set}.{$name}");
                $texts[$set][$name] = is_string($text) ? mb_substr($text, 0, self::LENGTHS[$name]) : null;
            }
        }

        $setting = new OutgoingSetting(['key' => $record->key, 'is_active' => true, 'texts' => $texts]);
        $setting->layout = is_string($layout) && app(Layouts::class)->isName($layout) ? $layout : null;

        return $setting;
    }

    /**
     * The letter and the short text of the invented record, in each of the message's languages.
     *
     * @return list<array{language: string, subject: string, html: string, short: string|null, link: string|null, fellBack: bool}>
     */
    private static function preview(OutgoingSetting $record, Component $livewire): array
    {
        $message = self::messageOf($record);

        if ($message === null) {
            return [];
        }

        $setting = self::typed($record, $livewire);
        $letters = [];

        foreach (self::sets($message) as $locale) {
            $composed = app(Composer::class)->compose($message, $setting, $message->sample(), $locale);
            $letters[] = [
                'language' => app(ContentLocales::class)->language($locale)->native,
                'subject' => $composed->title,
                'html' => (string) $composed->letter?->html,
                'short' => $message::audience() === Audience::Team ? $composed->html() : null,
                'link' => $composed->url === null ? null : $composed->linkLabel(),
                'fellBack' => $composed->letter?->fellBack === true,
            ];
        }

        return $letters;
    }

    private static function sendTest(OutgoingSetting $record, Component $livewire, HataUser $user): void
    {
        $message = self::messageOf($record);

        if ($message === null) {
            return;
        }

        $channels = [];

        if ($message::audience() === Audience::Team) {
            $ids = array_filter((array) data_get($livewire, 'data.channels'), is_numeric(...));
            $channels = ChannelConnection::query()->whereKey($ids)->where('is_active', true)->orderBy('id')->get()->all();

            if ($channels === []) {
                Notification::make()->title((string) __('hata::outbox.test.no_channel'))->warning()->send();

                return;
            }
        }

        $address = $user instanceof Model ? (string) $user->getAttribute('email') : '';
        $failures = Hata::outbox()->test($message, self::typed($record, $livewire), $channels, $address);

        if ($failures === []) {
            Notification::make()->title((string) __('hata::outbox.test.sent'))->success()->send();

            return;
        }

        Notification::make()->title((string) __('hata::outbox.test.failed'))->body(implode(' ', $failures))->danger()->send();
    }
}
