<?php

use Hata\Support\Evaluator;
use Illuminate\Database\Eloquent\Model;
use Tests\Fixtures\Resources\Note;

it('calls a closure by the names of its parameters, else by their place', function () {
    expect(Evaluator::evaluate(fn (string $label, string $value): string => $label.$value, ['value' => 'v', 'label' => 'l']))->toBe('lv')
        ->and(Evaluator::evaluate(fn ($a, $b): string => $a.$b, ['value' => 'v', 'label' => 'l']))->toBe('vl')
        ->and(Evaluator::evaluate(fn ($state, $other = 'd'): string => $state.$other, ['state' => 's', 'operation' => 'edit']))->toBe('sd')
        ->and(Evaluator::evaluate(fn (): string => 'none', ['state' => 's']))->toBe('none');
});

it('gives a parameter typed with a class the value of that type, whatever its name', function () {
    $note = new Note(['title' => 'A note']);

    expect(Evaluator::evaluate(fn (Note $thing): string => (string) $thing->title, ['record' => null], [Model::class => $note]))->toBe('A note')
        ->and(Evaluator::evaluate(fn (Model $it): string => $it::class, [], [Model::class => $note]))->toBe(Note::class)
        // by name first: `$record` gets the named value even when a typed one is there
        ->and(Evaluator::evaluate(fn ($record): mixed => $record, ['record' => 'named'], [Model::class => $note]))->toBe('named');
});

it('gives a typed parameter nothing typed its default', function () {
    expect(Evaluator::evaluate(fn (?Note $note = null): string => $note === null ? 'none' : 'some', ['label' => 'l']))->toBe('none');
});
