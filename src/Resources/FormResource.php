<?php

namespace Hata\Resources;

use Closure;
use Hata\Actions\DeleteAction;
use Hata\Blocks\MenuLink;
use Hata\Channels\Channels;
use Hata\Contracts\BotCheck;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Inbox\Widgets\FormsOffWidget;
use Hata\Models\ChannelConnection;
use Hata\Models\InboxForm;
use Hata\Resources\RelationManagers\ContentTabPosition;
use Hata\Resources\RelationManagers\MessagesRelationManager;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use stdClass;

/**
 * The public forms: Hata's own (core) resource, at `<admin>/forms`, with the permissions `forms.*`. A form's page has
 * two tabs: its messages, and its settings with the address, an example of HTML and the channels it uses: picked by name,
 * nothing of their settings is shown (`ChannelResource`).
 *
 * The list costs a fixed number of queries: the page with its two counts, and the page's count.
 */
class FormResource extends Resource
{
    private const int DOMAINS_MAX = 50;

    private const int REDIRECT_MAX = 2048;

    /**
     * The column's (`smallint`).
     */
    private const int RATE_MAX = 65535;

    public static string $model = InboxForm::class;

    public function kind(): ResourceKind
    {
        return ResourceKind::Core;
    }

    final public function key(): string
    {
        return 'forms';
    }

    public function modelLabel(): string
    {
        return (string) __('hata::inbox.forms.label');
    }

    public function pluralModelLabel(): string
    {
        return (string) __('hata::inbox.forms.title');
    }

    public function createLabel(): string
    {
        return (string) __('hata::inbox.forms.create');
    }

    public function newRecordHeading(): string
    {
        return (string) __('hata::inbox.forms.new');
    }

    public function navigationIcon(): string
    {
        return 'clipboard-document-list';
    }

    public function navigationGroup(): string
    {
        return 'forms';
    }

    public function navigationSort(): int
    {
        return 10;
    }

    public function recordTitleAttribute(): string
    {
        return 'name';
    }

    public function emptyStateHeading(): string
    {
        return 'hata::inbox.forms.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::inbox.forms.empty.text';
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->label('hata::inbox.forms.fields.name')->sortable(),
            ViewColumn::make('address')->view('hata::partials.admin.inbox.address-cell')->label('hata::inbox.forms.fields.address')->visibleFrom('md'),
            IconColumn::make('is_active')->boolean()->label('hata::inbox.forms.fields.is_active')->visibleFrom('md'),
            TextColumn::make('new_messages_count')->counts('newMessages')->label('hata::inbox.forms.columns.new')->sortable(),
            TextColumn::make('messages_count')->counts('messages')->label('hata::inbox.forms.columns.total')->sortable(),
        ];
    }

    public function form(): array
    {
        $saved = fn (?Model $record): bool => $record !== null;

        return [
            Section::make('hata::inbox.forms.sections.address')->description('hata::inbox.forms.address_hint')->schema([
                Placeholder::make('address')->blade('hata::partials.admin.inbox.form-address')->visible($saved),
            ]),
            Section::make('hata::inbox.forms.sections.settings')->schema([
                TextInput::make('name')->label('hata::inbox.forms.fields.name')->helperText('hata::inbox.forms.hints.name')->required(),
                TextInput::make('key')
                    ->label('hata::inbox.forms.fields.key')
                    ->helperText('hata::inbox.forms.hints.key')
                    ->placeholder('contact')
                    ->maxLength(InboxForm::KEY_MAX)
                    ->rules(['regex:'.InboxForm::KEY_PATTERN])
                    ->unique(),
                TextInput::make('redirect_url')
                    ->label('hata::inbox.forms.fields.redirect_url')
                    ->helperText('hata::inbox.forms.hints.redirect_url')
                    ->placeholder('/thanks')
                    ->maxLength(self::REDIRECT_MAX)
                    ->rules([self::redirectRule()]),
            ]),
            Section::make('hata::inbox.forms.sections.channels')->description('hata::inbox.forms.channels_hint')->schema([
                // the first label is for screen readers
                CheckboxList::make('channels')
                    ->label('hata::inbox.forms.sections.channels')
                    ->label(false)
                    ->relationship('channels', 'name')
                    ->descriptions(fn (): array => ChannelConnection::query()->toBase()->get(['id', 'type', 'is_active'])
                        ->mapWithKeys(fn (stdClass $channel): array => [$channel->id => app(Channels::class)->label($channel->type).($channel->is_active ? '' : ', '.__('hata::inbox.forms.channel_off'))])
                        ->all())
                    ->visible(fn (): bool => ChannelConnection::query()->exists()),
                Placeholder::make('channels_link')->blade('hata::partials.admin.inbox.form-channels'),
            ]),
            Section::make('hata::inbox.forms.sections.protection')->schema([
                Toggle::make('own_site_only')
                    ->label('hata::inbox.forms.fields.own_site_only')
                    ->helperText('hata::inbox.forms.hints.own_site_only')
                    ->default(true)
                    // a list that is not shown must not refuse the save
                    ->afterStateUpdatedJs("if (\$state) \$set('allowed_domains', '')"),
                Textarea::make('allowed_domains')
                    ->visibleJs("! \$get('own_site_only')")
                    ->label('hata::inbox.forms.fields.allowed_domains')
                    ->helperText('hata::inbox.forms.hints.allowed_domains')
                    ->placeholder('example.com')
                    ->rules([self::domainsRule()])
                    ->formatStateUsing(fn (mixed $state): string => is_array($state) ? implode("\n", $state) : (string) $state)
                    ->dehydrateStateUsing(fn (mixed $state): ?array => self::domains($state) ?: null),
                TextInput::make('rate_limit')
                    ->label('hata::inbox.forms.fields.rate_limit')
                    ->helperText('hata::inbox.forms.hints.rate_limit')
                    ->integer()
                    ->default(5)
                    ->required()
                    ->rules(['between:1,'.self::RATE_MAX]),
                Toggle::make('bot_check')
                    ->label('hata::inbox.forms.fields.bot_check')
                    ->helperText(app(BotCheck::class)->isActive() ? 'hata::inbox.forms.hints.bot_check' : 'hata::inbox.forms.hints.bot_check_off'),
            ]),
            Section::make('hata::inbox.forms.sections.example')->description('hata::inbox.forms.example_hint')->schema([
                Placeholder::make('example')->blade('hata::partials.admin.inbox.form-example')->visible($saved),
            ]),
            Section::make('hata::inbox.forms.sections.state')->aside()->schema([
                Toggle::make('is_active')->label('hata::inbox.forms.fields.is_active')->helperText('hata::inbox.forms.hints.is_active')->default(true),
                Toggle::make('notifies')->label('hata::inbox.forms.fields.notifies')->helperText('hata::inbox.forms.hints.notifies')->default(true),
            ]),
        ];
    }

    public function getRelations(): array
    {
        return [MessagesRelationManager::class];
    }

    /**
     * A form is opened for its messages; its settings are the last tab.
     */
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabPosition(): ContentTabPosition
    {
        return ContentTabPosition::After;
    }

    public function getContentTabLabel(): string
    {
        return (string) __('hata::inbox.forms.edit_tab');
    }

    public function recordActions(): array
    {
        return ['delete' => $this->deleteWithMessages(...)];
    }

    public function getHeaderActions(string $page): array
    {
        return $page === 'edit'
            ? ['delete' => fn (DeleteAction $action): DeleteAction => $this->deleteWithMessages($action)->inMenu()]
            : [];
    }

    /**
     * One at a time: its messages go with it, and the dialog says how many.
     */
    public function bulkActions(): array
    {
        return ['delete' => false];
    }

    /**
     * The messages go with their form, so deleting one that has some needs their permission too.
     */
    public function deletionDenial(Model $record, HataUser $user): ?string
    {
        return $record instanceof InboxForm && ! Gate::forUser($user)->allows('form-messages.delete') && $record->messages()->exists()
            ? (string) __('hata::inbox.forms.delete_denied')
            : null;
    }

    private function deleteWithMessages(DeleteAction $action): DeleteAction
    {
        return $action->modalDescription(fn (InboxForm $record, HataUser $user): string => $this->deletionDenial($record, $user)
            ?? trans_choice('hata::inbox.forms.delete_with_messages', $record->messages()->count()));
    }

    /**
     * A web page, or a page of this site: anything else, `javascript:` and `//host` among it, would send the visitor
     * where nobody meant.
     */
    private static function redirectRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $url = is_string($value) ? trim($value) : '';

            if ($url !== '' && (preg_match('~^(?:https?://|/)\S*$~iD', $url) !== 1 || ! MenuLink::isAllowedUrl($url))) {
                $fail((string) __('hata::inbox.forms.errors.redirect_url'));
            }
        };
    }

    private static function domainsRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $domains = self::domains($value);
            $label = '[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?';

            if (count($domains) > self::DOMAINS_MAX || ! array_all($domains, fn (string $domain): bool => strlen($domain) <= 253 && preg_match("/^{$label}(\\.{$label})*$/D", $domain) === 1)) {
                $fail((string) __('hata::inbox.forms.errors.allowed_domains', ['max' => self::DOMAINS_MAX]));
            }
        };
    }

    /**
     * The hosts in what was typed, one a line, as the check of a submission compares them; a line that holds none is
     * kept as it is, for the rule to refuse.
     *
     * @return list<string>
     */
    private static function domains(mixed $typed): array
    {
        $lines = array_filter(array_map(trim(...), preg_split('/[\r\n,]+/', is_string($typed) ? $typed : '') ?: []), fn (string $line): bool => $line !== '');

        return array_values(array_unique(array_map(fn (string $line): string => InboxForm::hostOf($line) ?? $line, $lines)));
    }

    public function getHeaderWidgets(): array
    {
        return FormsOffWidget::whileOff();
    }

    public function getRecordHeaderWidgets(): array
    {
        return FormsOffWidget::whileOff();
    }
}
