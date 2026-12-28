<?php

use App\Models\User;
use Hata\Enums\SystemRole;
use Tests\Fixtures\Resources\Machine;

it('opens a record by a click anywhere on its row, but not on its checkbox, its menu or after a selection', function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
    $machine = new Machine;
    $machine->forceFill(['name' => 'Drill'])->save();
    $list = route('admin.resources.index', ['resource' => 'browser-machines'], false);
    $row = "[data-test=list-row-{$machine->id}]";

    $page = visit($list)->assertNoJavaScriptErrors();
    $page->click("[data-test=select-record-{$machine->id}]")->assertPathIs($list);
    $page->click("{$row} td:last-child [data-flux-dropdown] > button")->assertPathIs($list);
    $page->script("getSelection().selectAllChildren(document.querySelector('{$row} a')); document.querySelector('{$row} td:nth-child(2)').click()");
    $page->assertPathIs($list);

    $page->script("getSelection().removeAllRanges(); document.querySelector('{$row} td:nth-child(2)').click()");
    $page->assertPathIs(route('admin.resources.edit', ['resource' => 'browser-machines', 'record' => $machine->id], false))->assertNoJavaScriptErrors();
});
