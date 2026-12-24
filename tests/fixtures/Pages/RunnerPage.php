<?php

namespace Tests\Fixtures\Pages;

use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Forms\Components\Step;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Set;
use Hata\Pages\Page;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * A page with a form, a table of array records and header, record and toolbar actions of every kind, for the runner's
 * tests: without a modal, confirmed, with a form and its hooks, halted, cancelled, failing validation, nested (an
 * extra footer action), in steps, hidden, unauthorized, disabled. `$log` records the hooks in order; `$ran` what the
 * last action did. A test may change `$rows` (the suite resets it).
 */
class RunnerPage extends Page
{
    /**
     * @var array<string, array<string, mixed>>
     */
    public static array $rows = [];

    /**
     * @var list<string>
     */
    public static array $log = [];

    public ?string $ran = null;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $stored = null;

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function defaultRows(): array
    {
        return [
            'aurora' => ['name' => 'Aurora'],
            'birch' => ['name' => 'Birch'],
        ];
    }

    public function title(): string
    {
        return 'Runner';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function form(): array
    {
        return [TextInput::make('title')->required()];
    }

    public function save(): void
    {
        $this->stored = $this->form->getState();
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }

    public function records(): array
    {
        return static::$rows;
    }

    public function getHeaderActions(): array
    {
        $log = fn (string $line) => function () use ($line): void {
            static::$log[] = $line;
        };

        return [
            Action::make('ping')->action(function (): void {
                $this->ran = 'ping';
            }),
            Action::make('confirmIt')->requiresConfirmation()->action(function (): void {
                $this->ran = 'confirmed';
            }),
            Action::make('rename')
                ->schema([TextInput::make('name')->required()->rules(['max:20'])])
                ->fillForm(['name' => 'Start'])
                ->beforeFormFilled($log('beforeFormFilled'))
                ->afterFormFilled($log('afterFormFilled'))
                ->beforeFormValidated($log('beforeFormValidated'))
                ->afterFormValidated($log('afterFormValidated'))
                ->before($log('before'))
                ->after($log('after'))
                ->successNotificationTitle('Renamed')
                ->action(function (array $data): void {
                    static::$log[] = 'action';
                    $this->ran = 'renamed '.$data['name'];
                }),
            Action::make('wipe')->color('danger')->action(function (): void {
                $this->ran = 'wiped';
            }),
            Action::make('wipeNow')->color('danger')->requiresConfirmation(false)->action(function (): void {
                $this->ran = 'wiped now';
            }),
            Action::make('liveForm')
                ->schema([
                    TextInput::make('name')->live()->afterStateUpdated(function (?string $state, ?string $old, Set $set): void {
                        static::$log[] = 'updated '.$old.' > '.$state;
                        $set('slug', strtolower((string) $state));
                    }),
                    TextInput::make('slug'),
                ])
                ->action(function (array $data): void {
                    $this->ran = 'live '.$data['slug'];
                }),
            Action::make('flow')
                ->requiresConfirmation()
                ->extraModalFooterActions([
                    Action::make('abandon')->cancelParentActions()->requiresConfirmation()->action(fn () => null),
                    Action::make('aside')->requiresConfirmation()->action(fn () => null),
                ])
                ->action(fn () => null),
            Action::make('halting')->requiresConfirmation()->action(function (Action $action): void {
                $this->ran = 'halted';
                $action->halt();
            }),
            Action::make('cancelling')->requiresConfirmation()->action(function (Action $action): void {
                $this->ran = 'cancelled';
                $action->cancel();
            }),
            Action::make('haltingFill')->requiresConfirmation()->mountUsing(function (Action $action): void {
                $this->ran = 'fill halted';
                $action->halt();
            })->action(fn () => null),
            Action::make('remembering')
                ->requiresConfirmation()
                ->mountUsing(fn (Action $action) => $action->mergeArguments(['seen' => 'first']))
                ->action(function (array $arguments): void {
                    $this->ran = 'saw '.($arguments['seen'] ?? 'nothing').' '.($arguments['row'] ?? '');
                }),
            Action::make('cancellingFill')->requiresConfirmation()->beforeFormFilled(function (Action $action): void {
                $this->ran = 'fill cancelled';
                $action->cancel();
            })->action(fn () => null),
            Action::make('refusing')
                ->schema([TextInput::make('name')])
                ->action(fn () => throw ValidationException::withMessages(['name' => 'Not this name.'])),
            Action::make('nested')
                ->schema([TextInput::make('name')])
                ->extraModalFooterActions([
                    Action::make('inner')
                        ->schema([TextInput::make('code')->required()])
                        ->action(function (array $data): void {
                            $this->ran = 'inner '.$data['code'];
                        }),
                ])
                ->action(function (array $data): void {
                    $this->ran = 'outer '.$data['name'];
                }),
            Action::make('wizard')
                ->steps([
                    Step::make('First')->schema([TextInput::make('name')->required()]),
                    Step::make('Second')->schema([TextInput::make('code')->required()]),
                ])
                ->action(function (array $data): void {
                    $this->ran = 'wizard '.$data['name'].' '.$data['code'];
                }),
            Action::make('away')->successRedirectUrl('/admin')->action(fn () => null),
            Action::make('hiddenOne')->hidden()->action(function (): void {
                $this->ran = 'hidden';
            }),
            Action::make('denied')->authorize(fn (): bool => false)->action(function (): void {
                $this->ran = 'denied';
            }),
            Action::make('off')->disabled()->action(function (): void {
                $this->ran = 'off';
            }),
            Action::make('docs')->url('https://example.com/docs', true),
            ActionGroup::make([
                Action::make('grouped')->action(function (): void {
                    $this->ran = 'grouped';
                }),
            ]),
        ];
    }

    public function recordActions(): array
    {
        return [
            Action::make('stamp')->action(function (Model $record): string {
                $this->ran = 'stamp '.$record->getKey();

                return 'Stamped';
            }),
            Action::make('describe')
                ->requiresConfirmation()
                ->modalDescription(fn (Model $record): string => 'About '.$record->getAttribute('name'))
                ->action(function (Model $record): void {
                    $this->ran = 'described '.$record->getKey();
                }),
            Action::make('annotate')
                ->schema([TextInput::make('note')->required(fn (?Model $record): bool => $record !== null)])
                ->action(function (Model $record, array $data): void {
                    $this->ran = 'annotated '.$record->getKey().' '.$data['note'];
                }),
            Action::make('notBirch')
                ->hidden(fn (Model $record): bool => $record->getKey() === 'birch')
                ->action(function (Model $record): void {
                    $this->ran = 'notBirch '.$record->getKey();
                }),
        ];
    }

    public function toolbarActions(): array
    {
        return [
            Action::make('importRows')->action(function (): void {
                $this->ran = 'imported';
            }),
        ];
    }
}
