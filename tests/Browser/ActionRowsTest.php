<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Hata;

it('adds, drags and removes rows in an action\'s dialog, and saves them as drawn', function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
    $saved = new ArrayObject;

    Hata::headerActions('resources.machines')->add(
        Action::make('lines')->label('Edit lines')->button()
            ->schema([Repeater::make('lines')->schema([TextInput::make('name')])])
            ->fillForm(['lines' => [['name' => 'one'], ['name' => 'two']]])
            ->action(function (array $data) use ($saved): void {
                $saved->append($data);
            }),
    );

    $names = 'Array.from(document.querySelectorAll("[data-test=repeater-lines] [data-sort-row] input[type=text]")).map((input) => input.value)';
    // the dialog is drawn after a request, so the handle may not be there yet
    $sorter = 'document.querySelector("[data-test=repeater-lines] [data-sort-handle]") && window.Alpine?.$data(document.querySelector("[data-test=repeater-lines] [data-sort-handle]"))?.sorter';

    $page = visit(route('admin.resources.index', ['resource' => 'machines']))->assertNoJavaScriptErrors();
    $page->click('Edit lines');
    $this->waitUntil($page, $sorter);

    $page->click('[data-test="repeater-lines-add"]');
    $this->waitUntil($page, $names.'.length === 3');
    $page->fill('[data-test="repeater-lines-row-2"] input[type="text"]', 'three');
    $this->waitUntil($page, $sorter);

    $this->dragTo($page, '[data-test="repeater-lines-row-2"] [data-sort-handle]', '[data-test="repeater-lines-row-0"]', 60, 2);
    $this->waitUntil($page, $names.'[0] === "three"');

    $page->click('[data-test="repeater-lines-actions-1"] button[aria-haspopup]')->click('[data-test="repeater-lines-remove-1"]');
    $this->waitUntil($page, $names.'.length === 2');

    expect($page->script($names))->toBe(['three', 'two']);

    $page->click('Submit')->assertNoJavaScriptErrors();
    $this->waitUntil($page, '! document.querySelector("[data-test=repeater-lines]")');

    expect($saved->getArrayCopy())->toBe([['lines' => [['name' => 'three'], ['name' => 'two']]]]);
});
