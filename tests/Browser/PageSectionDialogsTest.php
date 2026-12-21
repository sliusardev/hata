<?php

use App\Models\User;
use Hata\Enums\SystemRole;

beforeEach(function () {
    seedRolesAndPermissions();

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

// whether the flyout of the given name is open
const FLYOUT_OPEN = 'document.querySelector("[data-test=side-modal-section-%d] dialog[open], dialog[open][data-test=side-modal-section-%d]") !== null';

// whether an element is drawn
const SHOWN = '(document.querySelector("[data-test=%s]")?.getClientRects().length ?? 0) > 0';

it('opens a page\'s section from its header, saves it with Ctrl+S and opens it again on its error', function () {
    $open = sprintf(FLYOUT_OPEN, 1, 1);
    $page = visit(route('admin.pages.modal-sections'))->assertNoJavaScriptErrors();

    // the header stands outside the form's Alpine scope: a section's own condition still follows the form there
    expect($page->script(sprintf(SHOWN, 'side-button-section-contacts')))->toBeFalse();
    $page->fill('[wire\\:model="data.name"]', 'Hata');
    $this->waitUntil($page, sprintf(SHOWN, 'side-button-section-contacts'));

    // Save refuses the empty field of the closed flyout, which opens
    expect($page->script($open))->toBeFalse();
    $page->click('[data-test=save-page]');
    $this->waitUntil($page, $open);

    // Ctrl+S inside it saves the form
    $page->fill('[wire\\:model="data.iban"]', 'UA1');
    $page->keys('[wire\\:model="data.iban"]', ['Control+s']);
    $this->waitUntil($page, 'Livewire.find(document.querySelector("[data-test=page-form-root]").closest("[wire\\\\:id]").getAttribute("wire:id")).get("saved").iban === "UA1"');

    // Done only closes it; its header button opens it, with what was typed
    $page->click('[data-test=side-modal-section-1] [data-test=side-modal-done]');
    $this->waitUntil($page, "!({$open})");
    $page->click('[data-test=side-button-section-bank]');
    $this->waitUntil($page, $open);
    expect($page->value('[wire\\:model="data.iban"]'))->toBe('UA1');
    $page->assertNoJavaScriptErrors();
});

it('opens a page\'s section from the "⋮" menu, on a phone the folded ones too', function () {
    $page = visit(route('admin.pages.modal-sections'))->assertNoJavaScriptErrors();

    $page->click('[data-test=header-more-button]');
    $this->waitUntil($page, sprintf(SHOWN, 'menu-side-section-notes'));
    expect($page->script(sprintf(SHOWN, 'menu-side-section-bank')))->toBeFalse();
    $page->click('[data-test=menu-side-section-notes]');
    $this->waitUntil($page, sprintf(FLYOUT_OPEN, 2, 2));

    $page = visit(route('admin.pages.modal-sections'))->resize(390, 844);
    $this->waitUntil($page, '!('.sprintf(SHOWN, 'side-button-section-bank').')');
    $page->click('[data-test=header-more-button]');
    $this->waitUntil($page, sprintf(SHOWN, 'menu-side-section-bank'));
    $page->click('[data-test=menu-side-section-bank]');
    $this->waitUntil($page, sprintf(FLYOUT_OPEN, 1, 1));
    $page->assertNoJavaScriptErrors();
});
