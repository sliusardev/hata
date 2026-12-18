<?php

namespace Hata\Support;

use Closure;
use Hata\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionParameter;
use WeakMap;

/**
 * Calls a closure of a site with what it asks for, as Filament does: a parameter gets its value by its name
 * (`fn (string $operation)`, `fn (?Model $record, array $data)`), else by its type (`fn (Get $read)`,
 * `fn (QuoteRequest $quote)`: the first value of `$typed` the type names, the class itself or an object of it), else
 * the value at its place in `$named` (so `fn ($v, $l)` works where `$value, $label` are given first), else its
 * default, else null. Shared by fields (`Field`), actions (`Hata\Actions\Action`) and their override maps.
 *
 * Each closure's parameters are read once (a `WeakMap` keyed by the closure, so a closure that goes away takes its
 * entry with it).
 */
final class Evaluator
{
    /**
     * @var WeakMap<Closure, list<array{name: string, default: mixed, optional: bool, type: string|null}>>|null
     */
    private static ?WeakMap $parameters = null;

    /**
     * @param  array<string, mixed>  $named  name => value, in the order of the closure's documented parameters
     * @param  array<string, mixed>  $typed  class => value: a parameter typed with that class, or one its value is an
     *                                       object of, gets it whatever its name
     */
    public static function evaluate(Closure $closure, array $named, array $typed = []): mixed
    {
        $parameters = self::parameters($closure);
        $positional = array_values($named);
        $arguments = [];
        $found = null;

        foreach ($parameters as $index => $parameter) {
            $arguments[] = match (true) {
                array_key_exists($parameter['name'], $named) => $named[$parameter['name']],
                $parameter['type'] !== null && self::typed($parameter['type'], $typed, $found) => $found,
                $parameter['type'] !== null && self::resolvable($parameter['type']) => app($parameter['type']),
                array_key_exists($index, $positional) && ! $parameter['optional'] => $positional[$index],
                default => $parameter['default'],
            };
        }

        return $closure(...$arguments);
    }

    /**
     * The class the closure's first parameter is typed with, or null (untyped, a built-in type, a union).
     */
    public static function firstParameterClass(Closure $closure): ?string
    {
        return self::parameters($closure)[0]['type'] ?? null;
    }

    /**
     * @return list<array{name: string, default: mixed, optional: bool, type: string|null}>
     */
    private static function parameters(Closure $closure): array
    {
        self::$parameters ??= new WeakMap;

        return self::$parameters[$closure] ??= array_map(
            fn (ReflectionParameter $parameter): array => [
                'name' => $parameter->getName(),
                'default' => $parameter->isDefaultValueAvailable() ? $parameter->getDefaultValue() : null,
                'optional' => $parameter->isOptional(),
                'type' => ($type = $parameter->getType()) instanceof ReflectionNamedType && ! $type->isBuiltin() ? $type->getName() : null,
            ],
            array_values(array_filter((new ReflectionFunction($closure))->getParameters(), fn (ReflectionParameter $parameter): bool => ! $parameter->isVariadic())),
        );
    }

    /**
     * Whether a class the call does not give is a service the container makes (`EmptyRecordTrash $emptyTrash`), as
     * Filament's closures take them: bound, or a concrete class that is not a model, a component or an action (those
     * come from the call or not at all).
     */
    private static function resolvable(string $type): bool
    {
        if (app()->bound($type)) {
            return true;
        }

        return class_exists($type) && (new \ReflectionClass($type))->isInstantiable()
            && ! is_a($type, Model::class, true)
            && ! is_a($type, Component::class, true)
            && ! is_a($type, Action::class, true);
    }

    /**
     * Whether a value of `$typed` fits the type: given under that class, or an object of it.
     *
     * @param  array<string, mixed>  $typed
     */
    private static function typed(string $type, array $typed, mixed &$found): bool
    {
        if (array_key_exists($type, $typed)) {
            $found = $typed[$type];

            return true;
        }

        foreach ($typed as $value) {
            if ($value instanceof $type) {
                $found = $value;

                return true;
            }
        }

        return false;
    }
}
