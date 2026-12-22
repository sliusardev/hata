<?php

namespace Hata\Resources;

use Closure;
use Hata\Actions\Action;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Step;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Models\UrlRedirect;
use Hata\Notifications\Notification;
use Hata\Redirects\InvalidAddress;
use Hata\Redirects\LivingPages;
use Hata\Redirects\OldAddress;
use Hata\Redirects\PastedList;
use Hata\Redirects\Redirects;
use Hata\Redirects\RowState;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Hata\Tables\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * The redirects from old addresses to new ones: Hata's own (core) resource, at `<admin>/redirects`, with the permissions
 * `redirects.*`. The rules are the model's (`UrlRedirect`); here they are said on the form's fields. "Paste a list" adds
 * many at once and shows what will become of each line before anything is stored.
 */
class RedirectResource extends Resource
{
    /**
     * Room for `PastedList::LINES_MAX` pairs of usual addresses.
     */
    private const int LIST_MAX = 800_000;

    public static string $model = UrlRedirect::class;

    public function kind(): ResourceKind
    {
        return ResourceKind::Core;
    }

    final public function key(): string
    {
        return 'redirects';
    }

    public function modelLabel(): string
    {
        return (string) __('hata::redirects.label');
    }

    public function pluralModelLabel(): string
    {
        return (string) __('hata::redirects.title');
    }

    public function createLabel(): string
    {
        return (string) __('hata::redirects.create');
    }

    public function newRecordHeading(): string
    {
        return (string) __('hata::redirects.new');
    }

    public function navigationIcon(): string
    {
        return 'arrow-uturn-right';
    }

    public function navigationGroup(): string
    {
        return 'administration';
    }

    public function navigationSort(): int
    {
        return 25;
    }

    public function recordTitleAttribute(): string
    {
        return 'source';
    }

    public function perPage(): int
    {
        return 25;
    }

    public function emptyStateHeading(): string
    {
        return 'hata::redirects.empty.heading';
    }

    public function emptyStateDescription(): string
    {
        return 'hata::redirects.empty.text';
    }

    public function table(): array
    {
        return [
            TextColumn::make('source')->label('hata::redirects.fields.source')->limit(60)->tooltip(fn (Model $record): string => (string) $record->getAttribute('source'))->sortable(),
            TextColumn::make('target')->label('hata::redirects.fields.target')->limit(60)->tooltip(fn (Model $record): string => (string) $record->getAttribute('target'))->visibleFrom('md'),
            IconColumn::make('is_active')->boolean()->label('hata::redirects.columns.is_active')->visibleFrom('md'),
            TextColumn::make('hits')->label('hata::redirects.columns.hits')->sortable()->visibleFrom('md'),
            ViewColumn::make('last_hit_at')->view('hata::partials.admin.redirects.last-hit-cell')->label('hata::redirects.columns.last_hit_at')->sortable()->visibleFrom('lg'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'unused' => Tab::make('hata::redirects.tabs.unused')->modifyQueryUsing(fn (Builder $query) => $query->where('hits', 0))->badge(),
        ];
    }

    public function form(): array
    {
        return [
            Section::make('hata::redirects.sections.addresses')->schema([
                TextInput::make('source')
                    ->label('hata::redirects.fields.source')
                    ->helperText('hata::redirects.hints.source')
                    ->placeholder('/old-page.html')
                    ->maxLength(OldAddress::MAX)
                    ->required(),
                TextInput::make('target')
                    ->label('hata::redirects.fields.target')
                    ->helperText('hata::redirects.hints.target')
                    ->placeholder('/new-page')
                    ->maxLength(OldAddress::MAX)
                    ->required(),
                Select::make('status')
                    ->label('hata::redirects.fields.status')
                    ->helperText('hata::redirects.hints.status')
                    ->options([301 => 'hata::redirects.statuses.301', 302 => 'hata::redirects.statuses.302'])
                    ->selectablePlaceholder(false)
                    ->default('301')
                    ->required(),
                TextInput::make('note')->label('hata::redirects.fields.note')->helperText('hata::redirects.hints.note'),
            ]),
            Section::make('hata::redirects.sections.state')->aside()->schema([
                Toggle::make('is_active')->label('hata::redirects.fields.is_active')->helperText('hata::redirects.hints.is_active')->default(true),
                Placeholder::make('usage')->blade('hata::partials.admin.redirects.usage')->visible(fn (?Model $record): bool => $record !== null),
            ]),
        ];
    }

    public function beforeCreate(Model $record, array $data): void
    {
        $this->assertWorks($record, $data);
    }

    public function beforeSave(Model $record, array $data): void
    {
        $this->assertWorks($record, $data);
    }

    /**
     * A redirect from a page that opens is stored, since the page may be deleted later, but it does nothing now.
     */
    public function afterCommit(Model $record, string $operation): void
    {
        if ($operation !== 'delete' && $record instanceof UrlRedirect && $record->is_active && app(LivingPages::class)->hides(OldAddress::parse($record->source))) {
            Notification::make()
                ->title((string) __('hata::redirects.opens.title'))
                ->body((string) __('hata::redirects.opens.text', ['address' => $record->source]))
                ->warning()
                ->persistent()
                ->send();
        }
    }

    public function getHeaderActions(string $page): array
    {
        return $page === 'index' ? [$this->pasteAction()] : [];
    }

    private function pasteAction(): Action
    {
        return Action::make('paste')
            ->label('hata::redirects.paste.action')
            ->icon('clipboard-document-list')
            ->button()
            ->outlined()
            ->authorize(fn (HataUser $user): bool => $this->allows('create', $user))
            ->modalHeading('hata::redirects.paste.action')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('hata::redirects.paste.submit')
            ->steps([
                Step::make('hata::redirects.paste.steps.list')->schema([
                    Textarea::make('pairs')
                        ->label('hata::redirects.paste.label')
                        ->helperText('hata::redirects.paste.hint')
                        ->placeholder("/old-page.html → /new-page\n/shop/item?id=5 → /shop/item-5")
                        ->rows(12)
                        ->maxLength(self::LIST_MAX)
                        ->rules([self::linesRule()])
                        ->required(),
                ]),
                Step::make('hata::redirects.paste.steps.check')->schema(fn (Component $livewire): array => [
                    Placeholder::make('preview')->content(fn (): HtmlString => self::preview($livewire)),
                ]),
            ])
            ->action(function (array $data, Action $action): string {
                $list = app(Redirects::class)->put(PastedList::pairs((string) $data['pairs']));
                $added = $list->count(RowState::Added);

                if ($added === 0) {
                    Notification::make()->title((string) __('hata::redirects.paste.nothing'))->warning()->send();
                    $action->halt();
                }

                return trans_choice('hata::redirects.paste.added', $added);
            });
    }

    /**
     * What becomes of each line, once the second step is open; the list is read again on submit.
     */
    private static function preview(Component $livewire): HtmlString
    {
        $text = data_get($livewire, 'mountedActionsData.0.pairs');

        if ((int) data_get($livewire, 'mountedActions.0.step') !== 1 || ! is_string($text)) {
            return new HtmlString('');
        }

        return new HtmlString(view('hata::partials.admin.redirects.preview', [
            'list' => app(Redirects::class)->check(PastedList::pairs($text)),
        ])->render());
    }

    private static function linesRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && count(PastedList::pairs($value)) > PastedList::LINES_MAX) {
                $fail((string) __('hata::redirects.paste.too_many', ['max' => PastedList::LINES_MAX]));
            }
        };
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function assertWorks(Model $record, array $data): void
    {
        try {
            if ($record instanceof UrlRedirect) {
                (clone $record)->fill(Arr::only($data, ['source', 'target', 'is_active']))->settle();
            }
        } catch (InvalidAddress $refused) {
            throw ValidationException::withMessages(['data.'.$refused->field => $refused->text()]);
        }
    }
}
