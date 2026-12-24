<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Actions\ActionPlace;
use Hata\Actions\BulkAction;
use Hata\Hata;
use Livewire\Livewire;
use PHPUnit\Framework\ExpectationFailedException;
use Tests\Fixtures\Pages\RunnerPage;

beforeEach(function () {
    seedRolesAndPermissions();
    RunnerPage::$rows = RunnerPage::defaultRows();
    RunnerPage::$log = [];
    Hata::pages()->add(RunnerPage::class);
    test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
});

it('runs an action without a modal at its mount, in one request, and unmounts it', function () {
    Livewire::test(RunnerPage::class)
        ->mountAction('ping')
        ->assertSet('ran', 'ping')
        ->assertSet('mountedActions', []);
});

it('opens a confirmation, runs nothing until it is submitted, then runs once', function () {
    $component = Livewire::test(RunnerPage::class)
        ->mountAction('confirmIt')
        ->assertActionMounted('confirmIt')
        ->assertSet('ran', null)
        ->assertSeeHtml('data-test="action-modal-confirmIt"')
        ->assertSee(__('hata::actions.modal.confirm'));

    $component->callMountedAction()
        ->assertSet('ran', 'confirmed')
        ->assertActionNotMounted();
});

it('asks first for a danger action without requiresConfirmation(), unless it says requiresConfirmation(false)', function () {
    $component = Livewire::test(RunnerPage::class)
        ->mountAction('wipe')
        ->assertActionMounted('wipe')
        ->assertSet('ran', null)
        ->assertSeeHtml('data-test="action-modal-wipe"');

    $component->callMountedAction()->assertSet('ran', 'wiped')->assertActionNotMounted();

    Livewire::test(RunnerPage::class)->mountAction('wipeNow')->assertSet('ran', 'wiped now')->assertSet('mountedActions', []);
});

it('asks first for a danger bulk action and a danger link asks nothing', function () {
    expect(BulkAction::make('purge')->color('danger')->action(fn () => null)->isConfirmationRequired())->toBeTrue()
        ->and(Action::make('peek')->color('danger')->url('/x')->isConfirmationRequired())->toBeFalse()
        ->and(Action::make('peek')->color('danger')->url('/x')->problemIn(ActionPlace::Header))->toBeNull();
});

it('fills a form, validates it, calls the hooks in order and sends the success notification', function () {
    Livewire::test(RunnerPage::class)
        ->mountAction('rename')
        ->assertActionDataSet(['name' => 'Start'])
        ->setActionData(['name' => ''])
        ->callMountedAction()
        ->assertHasActionErrors(['name'])
        ->assertActionMounted('rename')
        ->assertSet('ran', null)
        ->setActionData(['name' => 'Done'])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertSet('ran', 'renamed Done')
        ->assertNotified('Renamed')
        ->assertActionNotMounted();

    expect(RunnerPage::$log)->toBe([
        'beforeFormFilled', 'afterFormFilled',
        'beforeFormValidated',
        'beforeFormValidated', 'afterFormValidated', 'before', 'action', 'after',
    ]);
});

it('runs callAction as the user does: mount, fill, submit', function () {
    Livewire::test(RunnerPage::class)
        ->callAction('rename', data: ['name' => 'Called'])
        ->assertSet('ran', 'renamed Called');
});

it('keeps the modal on halt() and closes it on cancel()', function () {
    Livewire::test(RunnerPage::class)
        ->callAction('halting')
        ->assertSet('ran', 'halted')
        ->assertActionHalted('halting');

    Livewire::test(RunnerPage::class)
        ->callAction('cancelling')
        ->assertSet('ran', 'cancelled')
        ->assertActionNotMounted();
});

it('keeps the modal on halt() and closes it on cancel() while its form is filled', function () {
    Livewire::test(RunnerPage::class)
        ->mountAction('haltingFill')
        ->assertSet('ran', 'fill halted')
        ->assertActionMounted('haltingFill')
        ->assertActionHalted('haltingFill');

    Livewire::test(RunnerPage::class)
        ->mountAction('cancellingFill')
        ->assertSet('ran', 'fill cancelled')
        ->assertActionNotMounted();
});

it('shows a ValidationException the action throws on its form\'s fields', function () {
    Livewire::test(RunnerPage::class)
        ->callAction('refusing', data: ['name' => 'x'])
        ->assertHasActionErrors(['name'])
        ->assertActionMounted('refusing');
});

it('follows the redirect an action asks for', function () {
    Livewire::test(RunnerPage::class)
        ->mountAction('away')
        ->assertRedirect('/admin');
});

it('refuses a forged call: an unknown name 404, a hidden, unauthorized or disabled action 403, a link never mounts', function (string $name, int $status) {
    $component = Livewire::test(RunnerPage::class);
    $component->call('mountAction', $name, [], ['placement' => 'header'])->assertStatus($status);

    expect(RunnerPage::$log)->toBe([]);
})->with([
    'unknown' => ['forged', 404],
    'hidden' => ['hiddenOne', 403],
    'unauthorized' => ['denied', 403],
    'disabled' => ['off', 403],
    'a link' => ['docs', 404],
    'a record action named in the header' => ['stamp', 404],
]);

it('refuses a context it does not know and a field action whose form names nothing', function (array $context) {
    Livewire::test(RunnerPage::class)->call('mountAction', 'ping', [], $context)->assertNotFound();
})->with([
    'no placement' => [[]],
    'an unknown placement' => [['placement' => 'sidebar']],
    'a field of no form' => [['placement' => 'field', 'form' => 'settings', 'path' => 'name']],
    'a field of an action not mounted' => [['placement' => 'field', 'form' => 'mountedActionsData.0', 'path' => 'name']],
    'a context value of another kind' => [['placement' => 'header', 'table' => ['main']]],
]);

it('runs a record action on the record of its row, found through the table, and refuses one it hides for that record', function () {
    Livewire::test(RunnerPage::class)
        ->callAction('stamp', record: 'birch')
        ->assertSet('ran', 'stamp birch')
        ->assertNotified('Stamped');

    Livewire::test(RunnerPage::class)
        ->assertActionVisible('notBirch', record: 'aurora')
        ->assertActionHidden('notBirch', record: 'birch')
        ->call('mountAction', 'notBirch', [], ['placement' => 'record', 'table' => 'main', 'record' => 'birch'])
        ->assertForbidden();
});

it('answers a record outside the table with the record-gone toast and runs nothing', function () {
    Livewire::test(RunnerPage::class)
        ->call('mountAction', 'stamp', [], ['placement' => 'record', 'table' => 'main', 'record' => 'forged'])
        ->assertSet('ran', null)
        ->assertNotified(__('hata::common.actions.record_gone'))
        ->assertActionNotMounted();

    // a header context that names a record, or a table it has not
    Livewire::test(RunnerPage::class)->call('mountAction', 'ping', [], ['placement' => 'header', 'record' => 'aurora'])->assertNotFound();
    Livewire::test(RunnerPage::class)->call('mountAction', 'stamp', [], ['placement' => 'record', 'table' => 'other', 'record' => 'aurora'])->assertNotFound();
});

it('runs a toolbar action and draws the header, record and toolbar actions with their contexts', function () {
    $component = Livewire::test(RunnerPage::class)
        ->assertActionExists('importRows')
        ->callAction('importRows')
        ->assertSet('ran', 'imported');

    $html = $component->html();

    expect($html)->toContain('data-test="header-action-ping"')
        ->toContain('wire:click="mountAction(&#039;ping&#039;, {}, ')
        ->toContain('data-test="toolbar-action-importRows"')
        ->toContain('data-test="row-action-stamp-aurora"')
        ->toContain('data-test="action-grouped"')
        ->not->toContain('header-action-hiddenOne')
        ->not->toContain('header-action-denied')
        ->toContain('href="https://example.com/docs"');
});

it('keeps the page form\'s state, errors and unsaved edits when an action\'s form fails and is cancelled', function () {
    $component = Livewire::test(RunnerPage::class)
        ->set('data.title', '')
        ->call('save')
        ->assertHasErrors(['data.title' => 'required'])
        ->set('data.title', 'Unsaved edit');

    $component->mountAction('rename')
        ->setActionData(['name' => str_repeat('x', 30)])
        ->callMountedAction()
        ->assertHasActionErrors(['name'])
        ->assertHasErrors(['data.title'])
        ->assertSet('data.title', 'Unsaved edit')
        ->assertNotDispatched('record-form-invalid');

    $component->call('unmountAction')
        ->assertActionNotMounted()
        ->assertHasNoErrors(['mountedActionsData.0.name'])
        ->assertHasErrors(['data.title'])
        ->assertSet('data.title', 'Unsaved edit')
        ->assertSet('mountedActionsData', []);

    // the page form saves as it would have
    $component->set('data.title', 'Saved')->call('save')->assertHasNoErrors()->assertSet('stored', ['title' => 'Saved']);
});

it('mounts an extra footer action on top, returns to the outer one with its data kept, and closing the outer clears both', function () {
    $component = Livewire::test(RunnerPage::class)
        ->mountAction('nested')
        ->setActionData(['name' => 'Kept'])
        ->mountAction('inner')
        ->assertActionMounted('inner')
        ->assertSet('mountedActions.1.context.placement', 'modalFooter');

    // cancelled: the outer is on top again, its data as it was
    $component->call('unmountAction')
        ->assertActionMounted('nested')
        ->assertActionDataSet(['name' => 'Kept']);

    // run: the inner validates on its own form, then runs, and the outer stays
    $component->mountAction('inner')
        ->callMountedAction()
        ->assertHasErrors(['mountedActionsData.1.code'])
        ->setActionData(['code' => 'X1'])
        ->callMountedAction()
        ->assertSet('ran', 'inner X1')
        ->assertActionMounted('nested')
        ->assertActionDataSet(['name' => 'Kept']);

    // the outer closed with the inner open: both go
    $component->mountAction('inner')
        ->call('unmountAction')
        ->call('unmountAction')
        ->assertSet('mountedActions', [])
        ->assertSet('mountedActionsData', []);

    // a footer action of an outer action that is not mounted is no action
    Livewire::test(RunnerPage::class)->call('mountAction', 'inner', [], ['placement' => 'modalFooter'])->assertNotFound();
});

it('moves through steps, validating only the current one on Next, and back at once', function () {
    $component = Livewire::test(RunnerPage::class)
        ->mountAction('wizard')
        ->assertSet('mountedActions.0.step', 0)
        ->call('mountedActionStep', 1)
        ->assertHasActionErrors(['name'])
        ->assertHasNoActionErrors(['code'])
        ->assertSet('mountedActions.0.step', 0)
        ->setActionData(['name' => 'Ann'])
        ->call('mountedActionStep', 1)
        ->assertSet('mountedActions.0.step', 1)
        ->assertSeeHtml('data-test="action-modal-steps"')
        ->call('mountedActionStep', 0)
        ->assertSet('mountedActions.0.step', 0)
        ->call('mountedActionStep', 1)
        ->setActionData(['code' => 'B2'])
        ->callMountedAction()
        ->assertSet('ran', 'wizard Ann B2');
});

it('keeps mountedActions out of the browser\'s reach', function () {
    Livewire::test(RunnerPage::class)->set('mountedActions', [['name' => 'ping', 'context' => ['placement' => 'header'], 'arguments' => [], 'step' => 0]]);
})->throws(Exception::class, 'Cannot update locked property');

it('lets a module add, change and remove a page\'s header action', function () {
    Hata::headerActions('pages.runner')
        ->add(Action::make('extra')->action(fn () => null))
        ->modify('ping', fn (Action $action) => $action->label('Pong'))
        ->remove('confirmIt');

    Livewire::test(RunnerPage::class)
        ->assertActionExists('extra')
        ->assertActionDoesNotExist('confirmIt')
        ->assertSee('Pong');
});

it('runs a live field\'s afterStateUpdated() in an action\'s form, with $old and $set over the action\'s state', function () {
    Livewire::test(RunnerPage::class)
        ->mountAction('liveForm')
        ->set('mountedActionsData.0.name', 'Hello')
        ->assertSet('mountedActionsData.0.slug', 'hello')
        ->set('mountedActionsData.0.name', 'World')
        ->assertSet('mountedActionsData.0.slug', 'world')
        ->callMountedAction()
        ->assertSet('ran', 'live world');

    expect(RunnerPage::$log)->toBe(['updated  > Hello', 'updated Hello > World']);
});

it('keeps the page form\'s errors when a step\'s Next fails, and shows the step\'s own', function () {
    $component = Livewire::test(RunnerPage::class)
        ->set('data.title', '')
        ->call('save')
        ->assertHasErrors(['data.title' => 'required'])
        ->mountAction('wizard')
        ->call('mountedActionStep', 1)
        ->assertHasErrors(['data.title', 'mountedActionsData.0.name'])
        ->assertSet('mountedActions.0.step', 0);

    $component->set('mountedActionsData.0.name', 'Ann')
        ->call('mountedActionStep', 1)
        ->assertHasErrors(['data.title'])
        ->assertHasNoErrors(['mountedActionsData.0.name'])
        ->assertSet('mountedActions.0.step', 1);
});

it('sends Enter to Next before the last step and to Submit on it', function () {
    $component = Livewire::test(RunnerPage::class)->mountAction('wizard');

    expect($component->html())->toContain('wire:submit="mountedActionStep(1)"')->not->toContain('wire:submit="callMountedAction"');

    $component->set('mountedActionsData.0.name', 'Ann')->call('mountedActionStep', 1);

    expect($component->html())->toContain('wire:submit="callMountedAction"');
});

it('names the mounted row\'s record in its modal, not the last row drawn', function () {
    $component = Livewire::test(RunnerPage::class)->mountAction('describe', record: 'aurora');

    expect($component->html())->toContain('About Aurora')->not->toContain('About Birch');

    $component->callMountedAction()->assertSet('ran', 'described aurora');
});

it('validates an action\'s form with its record: a rule closure reads it', function () {
    Livewire::test(RunnerPage::class)
        ->mountAction('annotate', record: 'birch')
        ->callMountedAction()
        ->assertHasActionErrors(['note'])
        ->assertSet('ran', null)
        ->setActionData(['note' => 'Tall'])
        ->callMountedAction()
        ->assertSet('ran', 'annotated birch Tall');
});

it('closes the actions below when a footer action that cancelParentActions() is closed, and only itself otherwise', function () {
    Livewire::test(RunnerPage::class)
        ->mountAction('flow')
        ->mountAction('aside', placement: 'modalFooter')
        ->call('unmountAction')
        ->assertActionMounted('flow')
        ->mountAction('abandon', placement: 'modalFooter')
        ->call('unmountAction')
        ->assertSet('mountedActions', []);
});

it('asserts a halt only when halt() ran in the last call', function () {
    $component = Livewire::test(RunnerPage::class)->mountAction('confirmIt');

    expect(fn () => $component->assertActionHalted('confirmIt'))->toThrow(ExpectationFailedException::class);
});

it('keeps what mountUsing() added to the arguments until the submit', function () {
    Livewire::test(RunnerPage::class)
        ->mountAction('remembering', arguments: ['row' => '7'])
        ->callMountedAction()
        ->assertSet('ran', 'saw first 7');
});
