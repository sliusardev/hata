<?php

namespace Hata\Actions\Testing;

use Hata\Actions\Action;
use Hata\Actions\ActionGroup;
use Hata\Actions\Contracts\HasActions;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use LogicException;
use PHPUnit\Framework\Assert;

/**
 * The action helpers on Livewire's `Testable` (Filament's names), registered by the service provider when the
 * application runs unit tests, for a site's suite and Hata's own:
 *
 * - `mountAction('archive')`, `mountAction('delete', record: $post)` (`table:` names a table, `main` by default),
 *   `mountAction('import', placement: 'toolbar')`: mounts it as its button would; without `placement` a record (or
 *   `records`) picks the row (or selection bar), else the first of header, toolbar and form that has it;
 * - `callAction('archive', data: [...], record:, records:, arguments:)`: mounts it, fills its form and submits it,
 *   the way the user does (an action without a modal runs at its mount); `records` selects those rows first;
 * - `setActionData([...])`, `callMountedAction()`;
 * - `assertActionExists()`, `assertActionDoesNotExist()`, `assertActionVisible()`, `assertActionHidden()` (with
 *   `record:`/`placement:` as above), `assertActionMounted()`, `assertActionHalted()` (still mounted after a call),
 *   `assertHasActionErrors(['title'])`, `assertActionDataSet(['title' => 'x'])`.
 */
class TestsActions
{
    public function register(): void
    {
        $helpers = $this;

        Testable::macro('mountAction', function (string $name, array $arguments = [], Model|int|string|null $record = null, ?string $table = null, ?string $placement = null, ?array $records = null) use ($helpers): object {
            /** @var Testable<Component> $this */
            return $helpers->mount($this, $name, $arguments, $record, $table, $placement, $records);
        });

        Testable::macro('callAction', function (string $name, array $data = [], Model|int|string|null $record = null, ?array $records = null, array $arguments = [], ?string $table = null, ?string $placement = null) use ($helpers): object {
            /** @var Testable<Component> $this */
            $before = count($helpers->component($this)->mountedActionStack());
            $helpers->mount($this, $name, $arguments, $record, $table, $placement, $records);

            // a refused mount (403, 404) leaves no component to read: the test asserts the status
            if ($this->instance() instanceof HasActions && count($helpers->component($this)->mountedActionStack()) > $before) {
                $helpers->setData($this, $data);
                $this->call('callMountedAction');
            }

            return $this;
        });

        Testable::macro('setActionData', function (array $data) use ($helpers): object {
            /** @var Testable<Component> $this */
            return $helpers->setData($this, $data);
        });

        Testable::macro('callMountedAction', function (array $arguments = []): object {
            /** @var Testable<Component> $this */
            return $this->call('callMountedAction', $arguments);
        });

        Testable::macro('assertActionExists', function (string $name, Model|int|string|null $record = null, ?string $table = null, ?string $placement = null) use ($helpers): object {
            /** @var Testable<Component> $this */
            Assert::assertNotNull($helpers->find($this, $name, $record, $table, $placement), "The action [{$name}] does not exist.");

            return $this;
        });

        Testable::macro('assertActionDoesNotExist', function (string $name, Model|int|string|null $record = null, ?string $table = null, ?string $placement = null) use ($helpers): object {
            /** @var Testable<Component> $this */
            Assert::assertNull($helpers->find($this, $name, $record, $table, $placement), "The action [{$name}] exists.");

            return $this;
        });

        Testable::macro('assertActionVisible', function (string $name, Model|int|string|null $record = null, ?string $table = null, ?string $placement = null) use ($helpers): object {
            /** @var Testable<Component> $this */
            Assert::assertTrue($helpers->visible($this, $name, $record, $table, $placement), "The action [{$name}] is not visible.");

            return $this;
        });

        Testable::macro('assertActionHidden', function (string $name, Model|int|string|null $record = null, ?string $table = null, ?string $placement = null) use ($helpers): object {
            /** @var Testable<Component> $this */
            Assert::assertFalse($helpers->visible($this, $name, $record, $table, $placement), "The action [{$name}] is visible.");

            return $this;
        });

        Testable::macro('assertActionMounted', function (string $name) use ($helpers): object {
            /** @var Testable<Component> $this */
            $mounted = $helpers->component($this)->mountedActionStack();
            Assert::assertSame($name, $mounted === [] ? null : $mounted[array_key_last($mounted)]['name'], "The action [{$name}] is not mounted.");

            return $this;
        });

        Testable::macro('assertActionNotMounted', function (?string $name = null) use ($helpers): object {
            /** @var Testable<Component> $this */
            $names = array_column($helpers->component($this)->mountedActionStack(), 'name');
            Assert::assertTrue($name === null ? $names === [] : ! in_array($name, $names, true), 'An action is mounted: ['.implode(', ', $names).'].');

            return $this;
        });

        Testable::macro('assertActionHalted', function (string $name) use ($helpers): object {
            /** @var Testable<Component> $this */
            // halt() was called in the last request (a modal stays open; cancel() is not a halt)
            Assert::assertSame($name, $helpers->component($this)->haltedActionName(), "The action [{$name}] did not halt in the last call.");

            return $this;
        });

        Testable::macro('assertHasActionErrors', function (array $keys = []) use ($helpers): object {
            /** @var Testable<Component> $this */
            return $this->assertHasErrors($helpers->errorKeys($this, $keys));
        });

        Testable::macro('assertHasNoActionErrors', function (array $keys = []) use ($helpers): object {
            /** @var Testable<Component> $this */
            // with no action mounted any more (it ran and closed): no error of any action's form is left
            if ($helpers->component($this)->mountedActionStack() === []) {
                $left = array_filter($this->errors()->keys(), fn (string $key): bool => str_starts_with($key, 'mountedActionsData.'));
                Assert::assertSame([], array_values($left), 'An action form error is left: '.implode(', ', $left));

                return $this;
            }

            return $this->assertHasNoErrors($helpers->errorKeys($this, $keys));
        });

        Testable::macro('assertActionDataSet', function (array $data) use ($helpers): object {
            /** @var Testable<Component> $this */
            $index = $helpers->topIndex($this);

            foreach ($data as $key => $value) {
                $this->assertSet("mountedActionsData.{$index}.{$key}", $value);
            }

            return $this;
        });
    }

    /**
     * @param  Testable<Component>  $testable
     * @param  array<string, mixed>  $arguments
     * @param  array<array-key, int|string|Model>|null  $records
     * @return Testable<Component>
     */
    public function mount(Testable $testable, string $name, array $arguments, Model|int|string|null $record, ?string $table, ?string $placement, ?array $records): Testable
    {
        if ($records !== null) {
            $testable->set('selected', array_map(fn (Model|int|string $key): string => (string) ($key instanceof Model ? $key->getKey() : $key), $records));
            $placement ??= 'bulk';
        }

        // a footer action of the top mounted action mounts on top of it
        if ($placement === null && $record === null && $this->component($testable)->mountedActionStack() !== [] && $this->footerAction($testable, $name)) {
            $placement = 'modalFooter';
        }

        return $testable->call('mountAction', $name, $arguments, $this->context($testable, $name, $record, $table, $placement));
    }

    /**
     * @param  Testable<Component>  $testable
     * @param  array<string, mixed>  $data
     * @return Testable<Component>
     */
    public function setData(Testable $testable, array $data): Testable
    {
        $index = $this->topIndex($testable);

        foreach ($data as $key => $value) {
            $testable->set("mountedActionsData.{$index}.{$key}", $value);
        }

        return $testable;
    }

    /**
     * @param  Testable<Component>  $testable
     */
    public function find(Testable $testable, string $name, Model|int|string|null $record, ?string $table, ?string $placement): ?Action
    {
        $context = $this->context($testable, $name, $record, $table, $placement);

        return $this->component($testable)->actionsIn($context['placement'], $context)->find($name);
    }

    /**
     * @param  Testable<Component>  $testable
     */
    public function visible(Testable $testable, string $name, Model|int|string|null $record, ?string $table, ?string $placement): bool
    {
        $context = $this->context($testable, $name, $record, $table, $placement);
        $component = $this->component($testable);
        $model = $record instanceof Model ? $record : null;

        if ($record !== null && $model === null) {
            $model = $component->findActionRecord($context);
        }

        foreach ($component->visibleActionsIn($context['placement'], $context, $model) as $item) {
            foreach ($item instanceof ActionGroup ? $item->getActions() : [$item] as $action) {
                if ($action->getName() === $name) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  Testable<Component>  $testable
     * @param  list<string>|array<string, string>  $keys
     * @return array<array-key, string>
     */
    public function errorKeys(Testable $testable, array $keys): array
    {
        $root = 'mountedActionsData.'.$this->topIndex($testable).'.';
        $prefixed = [];

        foreach ($keys as $key => $rule) {
            is_int($key) ? $prefixed[] = $root.$rule : $prefixed[$root.$key] = $rule;
        }

        return $prefixed;
    }

    /**
     * @param  Testable<Component>  $testable
     */
    public function topIndex(Testable $testable): int
    {
        $index = array_key_last($this->component($testable)->mountedActionStack());

        if ($index === null) {
            throw new LogicException('No action is mounted.');
        }

        return $index;
    }

    /**
     * @param  Testable<Component>  $testable
     */
    public function component(Testable $testable): HasActions
    {
        $component = $testable->instance();

        if (! $component instanceof HasActions) {
            throw new LogicException('The action helpers run on a component that runs actions ('.HasActions::class.').');
        }

        return $component;
    }

    /**
     * @param  Testable<Component>  $testable
     */
    private function footerAction(Testable $testable, string $name): bool
    {
        $component = $this->component($testable);
        $modals = $component->mountedActionModals();
        $top = $modals[array_key_last($component->mountedActionStack())] ?? null;

        return $top?->findExtraModalFooterAction($name) !== null;
    }

    /**
     * The context a button of this action sends.
     *
     * @param  Testable<Component>  $testable
     * @return array<string, mixed>
     */
    private function context(Testable $testable, string $name, Model|int|string|null $record, ?string $table, ?string $placement): array
    {
        $key = $record instanceof Model ? $record->getKey() : $record;

        if ($placement === null && $key !== null) {
            $placement = 'record';
        }

        $component = $this->component($testable);

        if ($placement === null) {
            foreach (['header', 'toolbar', 'form', 'bulk', 'widget'] as $candidate) {
                $probe = ['placement' => $candidate, 'table' => $table ?? 'main'];

                if ($component->actionsIn($candidate, $probe)->find($name) !== null) {
                    $placement = $candidate;

                    break;
                }
            }
        }

        $placement ??= 'header';
        $context = ['placement' => $placement];

        if (in_array($placement, ['record', 'bulk', 'toolbar'], true)) {
            $context['table'] = $table ?? 'main';
        }

        if ($key !== null) {
            $context['record'] = $key;
        }

        return $context;
    }
}
