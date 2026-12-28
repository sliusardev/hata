<?php

namespace Hata\Resources;

use Closure;
use Hata\Actions\Action;
use Hata\Actions\BulkAction;
use Hata\Actions\DeleteAction;
use Hata\Actions\EditAction;
use Hata\Contracts\HataUser;
use Hata\Enums\MessageStatus;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\Textarea;
use Hata\Inbox\Contacts;
use Hata\Inbox\MessageExporter;
use Hata\Inbox\Messages;
use Hata\Inbox\Widgets\FormsOffWidget;
use Hata\Models\InboxMessage;
use Hata\Resources\RelationManagers\DeliveriesRelationManager;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Hata\Tables\Filters\SelectFilter;
use Hata\Tables\Tab as ListTab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * What visitors sent to the public forms: Hata's own (core) resource, at `<admin>/form-messages`, with the permissions
 * `form-messages.view|edit|delete|export`. A message is written by its visitor alone, so there is no create; its page shows the
 * fields, takes a note and lists its deliveries. Whoever opens a new one with `edit` marks it read, for everyone.
 *
 * The list costs a fixed number of queries: the page, its count, the tabs' counts, the forms' names and the filter's,
 * and one for each kind of record the page's messages are about.
 */
class FormMessageResource extends Resource
{
    public static string $model = InboxMessage::class;

    protected static bool $automaticTabs = false;

    protected static ?string $exporter = MessageExporter::class;

    public function kind(): ResourceKind
    {
        return ResourceKind::Core;
    }

    final public function key(): string
    {
        return 'form-messages';
    }

    public function modelLabel(): string
    {
        return (string) __('hata::inbox.messages.label');
    }

    public function pluralModelLabel(): string
    {
        return (string) __('hata::inbox.messages.title');
    }

    public function navigationIcon(): string
    {
        return 'inbox';
    }

    public function navigationGroup(): string
    {
        return 'forms';
    }

    public function navigationSort(): int
    {
        return 20;
    }

    /**
     * Nobody creates a message here, a super admin neither.
     */
    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        return $action !== 'create' && parent::can($action, $user, $record);
    }

    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['form', 'subject']);
    }

    /**
     * Without the search text and what only the message's page shows.
     */
    public function getTableSelect(): array
    {
        return ['form_id', 'number', 'subject_type', 'subject_id', 'data', 'status', 'created_at'];
    }

    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function perPage(): int
    {
        return 25;
    }

    public function getRecordTitle(Model $record): string
    {
        return $record instanceof InboxMessage
            ? (string) __('hata::inbox.messages.record', ['number' => $record->number])
            : parent::getRecordTitle($record);
    }

    public function emptyStateHeading(): string
    {
        return 'hata::inbox.messages.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::inbox.messages.empty.text';
    }

    public function table(): array
    {
        return [
            ViewColumn::make('sender')->view('hata::partials.admin.inbox.sender-cell')->label('hata::inbox.messages.columns.sender'),
            ViewColumn::make('contact')->view('hata::partials.admin.inbox.contact-cell')->label('hata::inbox.messages.columns.contact')->visibleFrom('md'),
            TextColumn::make('form.name')->label('hata::inbox.messages.columns.form')->visibleFrom('lg'),
            ViewColumn::make('subject')->view('hata::partials.admin.inbox.subject-cell')->label('hata::inbox.messages.columns.subject')->visibleFrom('xl'),
            TextColumn::make('number')->label('hata::inbox.messages.columns.number')->formatStateUsing(fn (mixed $state): string => '#'.$state)->visibleFrom('lg'),
            ViewColumn::make('created_at')->view('hata::partials.admin.inbox.time-cell')->label('hata::inbox.messages.columns.created_at')->sortable(),
        ];
    }

    public function filters(): array
    {
        return [SelectFilter::make('form')->label('hata::inbox.messages.columns.form')->relationship('form', 'name')];
    }

    public function getTabs(): array
    {
        $tab = fn (string $name, MessageStatus ...$statuses): ListTab => ListTab::make("hata::inbox.messages.tabs.{$name}")
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $statuses))
            ->badge();

        return [
            'new' => $tab('new', MessageStatus::New),
            'all' => $tab('all', MessageStatus::New, MessageStatus::Read),
            'archive' => $tab('archive', MessageStatus::Archived),
            'spam' => $tab('spam', MessageStatus::Spam),
        ];
    }

    public function getDefaultActiveTab(): string
    {
        return 'new';
    }

    public function form(): array
    {
        return [
            Tabs::make('hata::inbox.messages.sections.fields')->tabs([
                Tab::make('hata::inbox.messages.sections.fields')->id('fields')->schema([
                    Placeholder::make('fields')->blade('hata::partials.admin.inbox.message-fields'),
                ]),
                Tab::make('JSON')->id('json')->schema([
                    Placeholder::make('json')->blade('hata::partials.admin.inbox.message-json'),
                ]),
            ]),
            Section::make('hata::inbox.messages.sections.note')->description('hata::inbox.messages.note_hint')->schema([
                // the first label is for screen readers
                Textarea::make('note')->label('hata::inbox.messages.sections.note')->label(false),
            ]),
            Section::make('hata::inbox.messages.sections.details')->aside()->schema([
                Placeholder::make('details')->blade('hata::partials.admin.inbox.message-details'),
            ]),
        ];
    }

    public function getRelations(): array
    {
        return [DeliveriesRelationManager::class];
    }

    /**
     * Opening a message reads it: only a new one, and only by someone who may change it, since "read" is one mark for
     * everyone. Called when the page opens and after Save, never on its other requests.
     */
    public function beforeFill(?Model $record): void
    {
        $user = Auth::user();

        if ($record instanceof InboxMessage && $record->status === MessageStatus::New && $user instanceof HataUser && $this->allows('edit', $user, $record)) {
            app(Messages::class)->markRead($record);
        }
    }

    public function recordActions(): array
    {
        return [
            'edit' => fn (EditAction $action): EditAction => $action->label('hata::inbox.messages.actions.open')->icon('envelope-open'),
            ...$this->statusActions(),
        ];
    }

    public function getHeaderActions(string $page): array
    {
        if ($page !== 'edit') {
            return [];
        }

        [$archive, $unarchive, $spam, $notSpam] = $this->statusActions();

        return [
            'delete' => fn (DeleteAction $action): DeleteAction => $action->inMenu(),
            Action::make('reply')
                ->label('hata::inbox.messages.actions.reply')
                ->icon('arrow-uturn-left')
                ->url(fn (InboxMessage $record): ?string => ($email = Contacts::email($record)) === null ? null : Contacts::mailto($email))
                ->visible(fn (?InboxMessage $record): bool => $record !== null && Contacts::email($record) !== null),
            $archive,
            $unarchive,
            $spam->inMenu(),
            $notSpam,
        ];
    }

    public function bulkActions(): array
    {
        $live = fn (?ListContext $context): bool => in_array($context?->tab, ['new', 'all'], true);

        return [
            BulkAction::make('markRead')
                ->label('hata::inbox.messages.actions.mark_read')
                ->icon('envelope-open')
                ->visible($live)
                ->authorize($this->mayEdit())
                ->fetchSelectedRecords(false)
                ->action(fn (Collection $records): string => trans_choice('hata::inbox.messages.done.read', app(Messages::class)->markRead($records))),
            BulkAction::make('archive')
                ->label('hata::inbox.messages.actions.archive')
                ->icon('archive-box')
                ->visible($live)
                ->authorize($this->mayEdit())
                ->fetchSelectedRecords(false)
                ->action(fn (Collection $records): string => trans_choice('hata::inbox.messages.done.archived_many', app(Messages::class)->archive($records))),
        ];
    }

    /**
     * To the archive and back, to spam and back: in the row and in the message's header.
     *
     * @return array{Action, Action, Action, Action}
     */
    private function statusActions(): array
    {
        $in = fn (MessageStatus ...$statuses): Closure => fn (?InboxMessage $record): bool => $record !== null && in_array($record->status, $statuses, true);

        return [
            Action::make('archive')
                ->label('hata::inbox.messages.actions.archive')
                ->icon('archive-box')
                ->visible($in(MessageStatus::New, MessageStatus::Read))
                ->authorize($this->mayEdit())
                ->action(function (InboxMessage $record): string {
                    app(Messages::class)->archive($record);

                    return (string) __('hata::inbox.messages.done.archived');
                }),
            Action::make('unarchive')
                ->label('hata::inbox.messages.actions.unarchive')
                ->icon('archive-box-arrow-down')
                ->visible($in(MessageStatus::Archived))
                ->authorize($this->mayEdit())
                ->action(function (InboxMessage $record): string {
                    app(Messages::class)->unarchive($record);

                    return (string) __('hata::inbox.messages.done.unarchived');
                }),
            Action::make('spam')
                ->label('hata::inbox.messages.actions.spam')
                ->icon('no-symbol')
                ->visible($in(MessageStatus::New, MessageStatus::Read, MessageStatus::Archived))
                ->authorize($this->mayEdit())
                ->action(function (InboxMessage $record, Component $livewire): string {
                    app(Messages::class)->markSpam($record);
                    $livewire->dispatch('hata-relations-refresh');

                    return (string) __('hata::inbox.messages.done.spam');
                }),
            Action::make('notSpam')
                ->label('hata::inbox.messages.actions.not_spam')
                ->icon('check-circle')
                ->visible($in(MessageStatus::Spam))
                ->authorize($this->mayEdit())
                ->action(function (InboxMessage $record, Component $livewire): string {
                    app(Messages::class)->release($record);
                    // the deliveries it now has, under it on its page
                    $livewire->dispatch('hata-relations-refresh');

                    return (string) __('hata::inbox.messages.done.not_spam');
                }),
        ];
    }

    /**
     * @return Closure(HataUser): bool
     */
    private function mayEdit(): Closure
    {
        return fn (HataUser $user): bool => $this->allows('edit', $user);
    }

    public function getHeaderWidgets(): array
    {
        return FormsOffWidget::whileOff();
    }
}
