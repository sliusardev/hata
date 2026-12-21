<?php

use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Actions\ActionList;
use Hata\Actions\ActionPlace;
use Hata\Actions\BulkAction;
use Hata\Hata;
use Illuminate\Support\Facades\Log;

/**
 * @return array<string, Action>
 */
function builtIns(): array
{
    return [
        'edit' => Action::make('edit')->url('/edit'),
        'delete' => Action::make('delete')->color('danger')->requiresConfirmation()->action(fn () => 'deleted')->guard(fn (): bool => true),
        'replicate' => Action::make('replicate')->action(fn () => null),
    ];
}

/**
 * @param  list<Action|ActionGroup>  $items
 * @return list<string>
 */
function names(array $items): array
{
    return array_map(fn (Action|ActionGroup $item): string => $item instanceof Action ? $item->getName() : 'group', $items);
}

it('keeps the built-ins in their order, an optional one off, and adds the owner\'s after them', function () {
    $list = ActionList::compile(builtIns(), [Action::make('stamp')->action(fn () => null)], 'record', [], 'the page [x]', optional: ['replicate']);

    expect(names($list->all()))->toBe(['edit', 'delete', 'stamp']);
});

it('drops a built-in with false, turns an optional one on with true, and changes one with a closure', function () {
    $list = ActionList::compile(builtIns(), [
        'edit' => false,
        'replicate' => true,
        'delete' => fn (Action $action) => $action->label('Remove'),
    ], 'record', [], 'the page [x]', optional: ['replicate']);

    expect(names($list->all()))->toBe(['delete', 'replicate'])
        ->and($list->find('delete')?->getLabel())->toBe('Remove');
});

it('keeps the built-in\'s guard when a closure returns another action of its class and name', function () {
    $base = ['delete' => Action::make('delete')->action(fn () => null)->guard(fn (): bool => false)];
    $list = ActionList::compile($base, ['delete' => fn (Action $action) => Action::make('delete')->action(fn () => 'mine')], 'record', [], 'the page [x]');

    expect($list->find('delete')?->isAuthorized())->toBeFalse();
});

it('refuses an owner\'s closure typed for another class', function () {
    ActionList::compile(builtIns(), ['delete' => fn (BulkAction $action) => $action->label('Never')], 'record', [], 'the page [x]');
})->throws(InvalidArgumentException::class);

it('refuses a name with no built-in, a value of another kind, an action of the wrong kind, and two of one name', function (array $map, string $placement, string $message) {
    expect(fn () => ActionList::compile($placement === 'bulk' ? [] : builtIns(), $map, $placement, [], 'the page [x]'))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'unknown name' => [['archive' => false], 'record', 'which is none of the built-in ones'],
    'another kind' => [['delete' => 'yes'], 'record', 'give true (turn it on), false (drop it) or a closure'],
    'not an action' => [['plain string'], 'record', 'add an Action'],
    'a record action in bulk' => [[Action::make('archive')->action(fn () => null)], 'bulk', 'is not a BulkAction'],
    'a bulk action in a row' => [[BulkAction::make('archive')->action(fn () => null)], 'record', 'is a BulkAction'],
    'two of one name' => [[Action::make('stamp')->action(fn () => null), Action::make('stamp')->action(fn () => null)], 'record', 'two actions named [stamp]'],
    'a name in kebab case' => [[Action::make('force-delete')->action(fn () => null)], 'record', 'camelCase'],
    'links and runs' => [[Action::make('both')->url('/x')->action(fn () => null)], 'record', 'both links'],
    'does nothing' => [[Action::make('idle')], 'record', 'neither links'],
]);

it('applies a module\'s registry after the owner: adds by order, then changes, then removals, widest first', function () {
    Hata::recordActions('pages.*')->add(Action::make('audit')->action(fn () => null), order: 15);
    Hata::recordActions('pages.reports')
        ->add(Action::make('export')->action(fn () => null))
        ->modify('delete', fn (Action $action) => $action->label('Bin'))
        ->modify('missing', fn (Action $action) => $action->label('Skipped quietly'))
        ->remove('edit');

    $list = ActionList::compile(builtIns(), [Action::make('stamp')->action(fn () => null)], 'record', ['pages.reports'], 'the page [reports]', optional: ['replicate']);

    expect(names($list->all()))->toBe(['audit', 'delete', 'export', 'stamp'])
        ->and($list->find('delete')?->getLabel())->toBe('Bin');

    // another page's list is not touched by the narrower target
    expect(names(ActionList::compile(builtIns(), [], 'record', ['pages.other'], 'the page [other]', optional: ['replicate'])->all()))
        ->toBe(['edit', 'audit', 'delete']);
});

it('leaves a module\'s change nothing to change when the owner dropped the built-in', function () {
    Hata::recordActions('pages.*')->modify('delete', fn (Action $action) => $action->label('Bin'));

    expect(names(ActionList::compile(builtIns(), ['delete' => false], 'record', ['pages.reports'], 'the page [reports]', optional: ['replicate'])->all()))
        ->toBe(['edit']);
});

it('gives every list its own copies, so a request\'s change never reaches the registry', function () {
    Hata::recordActions('pages.*')->add(Action::make('audit')->action(fn () => null));

    $first = ActionList::compile([], [], 'record', ['pages.reports'], 'the page [reports]')->find('audit');
    $first?->label('Changed in one request');

    expect(ActionList::compile([], [], 'record', ['pages.reports'], 'the page [reports]')->find('audit')?->getLabel())->toBe('Audit');
});

it('refuses a registry\'s action that does not fit its place, and a bulk action on a page', function () {
    Hata::recordActions('pages.*')->add(Action::make('idle'));

    expect(fn () => ActionList::compile([], [], 'record', ['pages.reports'], 'the page [reports]'))->toThrow(LogicException::class, 'neither links')
        ->and(fn () => Hata::bulkActions('pages.reports'))->toThrow(LogicException::class);
});

it('labels an action by the owner\'s lines, else Hata\'s, else its name in a sentence', function () {
    app('translator')->addLines(['hata_pages.reports.actions.stamp' => 'Stamp it'], 'en');

    $list = ActionList::compile([], [
        Action::make('stamp')->action(fn () => null),
        Action::make('delete')->action(fn () => null),
        Action::make('markShipped')->action(fn () => null),
        Action::make('own')->label('Own label')->action(fn () => null),
    ], 'record', [], 'the page [reports]', 'hata_pages.reports.actions');

    expect(array_map(fn (Action $action): string => $action->getLabel(), $list->actions()))
        ->toBe(['Stamp it', 'Delete', 'Mark shipped', 'Own label']);
});

it('keeps a group with its actions checked, after the owner\'s single ones', function () {
    $list = ActionList::compile([], [
        ActionGroup::make([Action::make('one')->action(fn () => null), Action::make('two')->action(fn () => null)]),
        Action::make('three')->action(fn () => null),
    ], 'record', [], 'the page [x]');

    expect(names($list->all()))->toBe(['group', 'three'])
        ->and(array_map(fn (Action $action): string => $action->getName(), $list->actions()))->toBe(['one', 'two', 'three'])
        ->and(fn () => ActionGroup::make([ActionGroup::make([])]))->toThrow(InvalidArgumentException::class, 'groups do not nest');
});

it('tells where each action fits', function () {
    expect(Action::make('go')->url('/x')->problemIn(ActionPlace::Record))->toBeNull()
        ->and(Action::make('go')->action(fn () => null)->problemIn(ActionPlace::Notification))->toContain('runs in the browser')
        ->and(Action::make('view_report')->url('/x')->problemIn(ActionPlace::Notification))->toBeNull()
        ->and(Action::make('icon')->iconButton()->action(fn () => null)->problemIn(ActionPlace::Header))->toContain('without an icon()')
        ->and(Action::make('both')->schema([])->steps([])->problemIn(ActionPlace::Header))->toBeNull();
});

it('refuses a module\'s modify() whose closure returns another kind of action, naming the key', function () {
    Hata::recordActions('pages.reports')->modify('delete', fn (Action $action) => BulkAction::make('delete')->action(fn () => null));

    expect(fn () => ActionList::compile(builtIns(), [], 'record', ['pages.reports'], 'the page [reports]', optional: ['replicate']))
        ->toThrow(InvalidArgumentException::class, "modify('delete')");
});

it('checks an action\'s footer actions as header ones', function (mixed $footer, string $message) {
    expect(fn () => Action::make('outer')->action(fn () => null)->extraModalFooterActions([$footer instanceof Closure ? $footer() : $footer])->getExtraModalFooterActions())
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a bulk action' => [fn () => BulkAction::make('inner')->action(fn () => null), "The action [outer]'s footer action [inner] is a BulkAction"],
    'one that does nothing' => [fn () => Action::make('idle'), 'footer action [idle] neither links'],
    'something else' => ['nope', 'footer action [0] is string, not an Action.'],
]);

it('refuses a footer action that does not fit when the list is compiled', function () {
    expect(fn () => ActionList::compile([], [Action::make('outer')->action(fn () => null)->extraModalFooterActions([Action::make('idle')])], 'header', [], 'the page [reports]'))
        ->toThrow(InvalidArgumentException::class, 'has the footer action [idle] neither links');
});

it('logs and leaves out a misfit footer action outside local and testing, so the modal still opens', function () {
    app()->detectEnvironment(fn (): string => 'production');
    Log::spy();

    $footer = Action::make('outer')->action(fn () => null)
        ->extraModalFooterActions(fn (): array => [Action::make('idle'), Action::make('fine')->action(fn () => null)])
        ->getExtraModalFooterActions();

    expect(array_map(fn (Action $action): string => $action->getName(), $footer))->toBe(['fine']);
    Log::shouldHaveReceived('warning')->once();
});
