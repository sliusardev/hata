<?php

namespace Hata\Pages;

use Livewire\Component;
use Livewire\Exceptions\MethodNotFoundException;
use ReflectionClass;
use ReflectionMethod;

/**
 * Which of a `Hata\Pages\Page`'s methods the browser may call. The base's public API is for the page's code and its
 * views (`records()`, `getTableRecords()`, `getEloquentQuery()`, `table()`, `title()`…); a Livewire call to one of them
 * would hand the browser every stored attribute of the records, so the browser may call only the base's actions:
 * the table's sort, filters, pages and record actions, and the form's. Every other public method the base declares
 * (with its traits) is refused as Livewire refuses a missing one (`MethodNotFoundException`), even when a page
 * overrides it; a method a page adds of its own (a public `save()`) is Livewire's to allow, as on any component.
 *
 * Checked before Livewire's own call hooks (`HataServiceProvider`): one `instanceof` per call of any component, and
 * for a page one array lookup; the list of the base's methods is read once per process.
 */
final class BrowserCalls
{
    /**
     * The base's methods the browser calls (from its views and Livewire's pagination).
     */
    public const ACTIONS = [
        'sortBy',
        'clearFilters',
        'confirmRowAction',
        'runRowAction',
        'runPendingRowAction',
        'confirmBulkAction',
        'runBulkAction',
        'runPendingBulkAction',
        'gotoPage',
        'nextPage',
        'previousPage',
        'setPage',
        'resetPage',
        'saveAndGo',
        'addRow',
        'removeRow',
        'moveRow',
        'moveRowTo',
        'cloneRow',
        'toggleRow',
        'toggleCheckboxListOptions',
        'searchFormSelect',
    ];

    /**
     * @var array<string, true>|null
     */
    private static ?array $refused = null;

    /**
     * @throws MethodNotFoundException when the component is a page and the method one of the base's that is not an action
     */
    public static function guard(mixed $component, mixed $method): void
    {
        if ($component instanceof Page && is_string($method) && isset(self::refused()[$method])) {
            throw new MethodNotFoundException($method);
        }
    }

    /**
     * The base's public methods (its traits' included, Livewire's `Component` left to Livewire) that are not actions.
     *
     * @return array<string, true>
     */
    private static function refused(): array
    {
        if (self::$refused !== null) {
            return self::$refused;
        }

        $refused = [];

        foreach ((new ReflectionClass(Page::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== Component::class) {
                $refused[$method->getName()] = true;
            }
        }

        return self::$refused = array_diff_key($refused, array_flip(self::ACTIONS));
    }
}
