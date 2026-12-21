<?php

use App\Models\User;
use Hata\Enums\SystemRole;
use Hata\Forms\Components\Select;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Tag;

beforeEach(function () {
    seedRolesAndPermissions();

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

function browserMachine(): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => 'Drill'])->save();

    return $machine;
}

it('attaches a record found by a server search in the manager\'s dialog when there are too many to list', function () {
    foreach (range(1, Select::SEARCH_RESULTS_LIMIT + 5) as $number) {
        (new Tag)->forceFill(['name' => sprintf('Tag %02d', $number)])->save();
    }
    $machine = browserMachine();

    $page = visit(route('admin.resources.edit', ['resource' => 'browser-machines', 'record' => $machine->id]))->assertNoJavaScriptErrors();
    $page->click('[data-test=relation-action-attach]');
    $this->waitUntil($page, '!!document.querySelector("[data-test=relation-dialog] [data-test=field-recordId] [data-test=searchable-trigger]")');

    // the select holds no option of its own: the list is the server's answer to what is typed
    expect($page->script('document.querySelectorAll("[data-test=relation-dialog] [data-test=field-recordId] select option[value]:not([value=\"\"])").length'))->toBe(0);

    $page->click('[data-test=relation-dialog] [data-test=field-recordId] [data-test=searchable-trigger]');
    $page->type('[data-test=searchable-search]', 'Tag 53');
    $this->waitUntil($page, '[...document.querySelectorAll("[role=option]")].some(o => o.textContent.trim() === "Tag 53")');
    expect($page->script('[...document.querySelectorAll("[role=option]")].map(o => o.textContent.trim())'))->toBe(['Tag 53']);

    $page->script('[...document.querySelectorAll("[role=option]")].find(o => o.textContent.trim() === "Tag 53").click()');
    $page->click('[data-test=action-modal-attach] [data-test=action-modal-submit]');
    $this->waitUntil($page, '!document.querySelector("[data-test=relation-dialog] [data-test=field-recordId]")?.checkVisibility()');

    expect($machine->tags()->pluck('name')->all())->toBe(['Tag 53']);
    $page->assertNoJavaScriptErrors();
});

it('folds and unfolds a card in the browser and keeps the choice for the next visit', function () {
    $machine = browserMachine();
    $url = route('admin.resources.edit', ['resource' => 'browser-machines', 'record' => $machine->id]);
    $body = '[data-test=form-section-details] [data-test=card-body]';

    $page = visit($url)->assertNoJavaScriptErrors();
    // folded by collapsed(): the field is in the page, hidden
    expect($page->script("document.querySelector('{$body}').checkVisibility()"))->toBeFalse()
        ->and($page->script("!!document.querySelector('{$body} [data-test=field-model]')"))->toBeTrue();

    $page->click('[data-test=form-section-details] [data-test=card-toggle]');
    $this->waitUntil($page, "document.querySelector('{$body}').checkVisibility()");
    expect($page->script('document.querySelector("[data-test=form-section-details] [data-test=card-toggle]").getAttribute("aria-expanded")'))->toBe('true');

    // persistCollapsed(): open on the next visit, from the first paint
    $page = $page->navigate($url);
    $this->waitUntil($page, 'document.readyState === "complete"');
    expect($page->script("document.querySelector('{$body}').checkVisibility()"))->toBeTrue();

    $page->click('[data-test=form-section-details] [data-test=card-toggle]');
    $this->waitUntil($page, "!document.querySelector('{$body}').checkVisibility()");
    $page = $page->navigate($url);
    $this->waitUntil($page, 'document.readyState === "complete"');
    expect($page->script("document.querySelector('{$body}').checkVisibility()"))->toBeFalse();
});
