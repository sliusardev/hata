<?php

namespace Tests\Fixtures\Pages;

use Hata\Exceptions\ProtectedActionException;
use Hata\Pages\Page;
use Hata\Tables\Actions\Action;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

/**
 * A page whose table of array records has record actions of every kind, for the record actions' tests: a menu action
 * and inline ones, a link, closures that read and set the page's state, a confirmed action, one that redirects, one
 * that refuses. A test may change `$rows` (the suite resets it).
 */
class ActionsPage extends Page
{
    /**
     * @var array<string, array<string, mixed>>
     */
    public static array $rows = [];

    /**
     * The key of the record the last action ran on (set by the actions' closures, through `$this`).
     */
    public ?string $ran = null;

    /**
     * Whether the `reveal` action is shown (read by its `visible()` closure, through `$this`).
     */
    public bool $revealed = false;

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function defaultRows(): array
    {
        return [
            'aurora' => ['name' => 'Aurora', 'locked' => false],
            'birch' => ['name' => 'Birch', 'locked' => true],
        ];
    }

    public function title(): string
    {
        return 'Actions';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }

    public function records(): array
    {
        return static::$rows;
    }

    public function recordActions(): array
    {
        return [
            Action::make('preview')->label('Preview')->icon('eye')
                ->action(function (Model $record): void {
                    $this->ran = (string) $record->getKey();
                }),
            Action::make('activate')->label('Activate')->button()->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Activate the theme')
                ->modalDescription(fn (Model $record): string => "Activate {$record->getAttribute('name')}?")
                ->modalSubmitActionLabel('Yes, activate')
                ->action(function (Model $record): string {
                    $this->ran = (string) $record->getKey();

                    return "Activated {$record->getAttribute('name')}";
                })
                ->hidden(fn (Model $record): bool => (bool) $record->getAttribute('locked')),
            Action::make('settings')->label('Settings')->icon('adjustments-horizontal')->iconButton()
                ->url(fn (Model $record): string => '/settings/'.$record->getKey()),
            Action::make('docs')->label('Docs')->link()->openUrlInNewTab()
                ->url(fn (Model $record): string => 'https://example.com/'.$record->getKey()),
            Action::make('reveal')->label('Reveal')
                ->action(fn (Model $record): string => 'Revealed')
                ->visible(fn (Model $record): bool => $this->revealed),
            Action::make('go')->label('Go')
                ->action(fn (Model $record): RedirectResponse => redirect()->route('admin.dashboard')),
            Action::make('refuse')->label('Refuse')->color('danger')
                ->action(fn (Model $record) => throw new ProtectedActionException('Not this one')),
            Action::make('guarded')->label('Guarded')
                ->authorize('roles.edit')
                ->action(fn (Model $record): string => 'Guarded ran'),
        ];
    }
}
