<?php

use Hata\Forms\Components\TextInput;

it('has no autocomplete hint unless one is given', function () {
    expect(TextInput::make('title')->getAutocomplete())->toBeNull()
        ->and(TextInput::make('name')->autocomplete('name')->getAutocomplete())->toBe('name');
});

it('falls back to new-password for a password, and keeps the given hint over it', function () {
    expect(TextInput::make('password')->password()->getAutocomplete())->toBe('new-password')
        ->and(TextInput::make('current_password')->password()->autocomplete('current-password')->getAutocomplete())->toBe('current-password')
        ->and(TextInput::make('password')->password()->autocomplete('current-password')->autocomplete(null)->getAutocomplete())->toBe('new-password');
});
