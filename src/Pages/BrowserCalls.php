<?php

namespace Hata\Pages;

use Hata\Livewire\Admin\MediaBatchPage;
use Hata\Livewire\Admin\ResourceFormPage;
use Hata\Livewire\Admin\ResourceListPage;
use Hata\Livewire\Admin\ThemeSettingsPage;
use Hata\Livewire\Notifications\DatabaseNotifications;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Widgets\ChartWidget;
use Hata\Widgets\NoticeWidget;
use Hata\Widgets\StatsOverviewWidget;
use Hata\Widgets\TableWidget;
use Hata\Widgets\Widget;
use Livewire\Component;
use Livewire\Exceptions\MethodNotFoundException;
use ReflectionClass;
use ReflectionMethod;

/**
 * Which methods of Hata's own Livewire components the browser may call: one rule for every engine base (`BASES`: the
 * pages, the dashboard, the resource list and form, a relation manager, the theme settings, the media batch page,
 * every widget base and the bell). A base's public API is for its code and its views (`records()`,
 * `getTableRecords()`, `getEloquentQuery()`, `table()`, `title()`…); a Livewire call to one of them would hand the browser what no column shows, so the browser may call only the
 * actions its views call (`ACTIONS`): the table's sort, filters, pages and record actions, the form's, the dialogs'.
 * Every other public method a base declares (with its traits) is refused as Livewire refuses a missing one
 * (`MethodNotFoundException`), even when a subclass overrides it, so a new public method on a base is refused until it
 * is listed here; a method a subclass adds of its own (a page's public `save()`) is Livewire's to allow, as on any
 * component.
 *
 * Checked before Livewire's own call hooks (`HataServiceProvider`): per call, one array lookup by the component's
 * class; the refused methods are read by reflection once per class and process.
 */
final class BrowserCalls
{
    /**
     * The engine's bases: a component that is one of them (or extends one) is guarded.
     *
     * @var list<class-string>
     */
    public const array BASES = [
        Page::class,
        Dashboard::class,
        ResourceListPage::class,
        ResourceFormPage::class,
        RelationManager::class,
        ThemeSettingsPage::class,
        MediaBatchPage::class,
        Widget::class,
        TableWidget::class,
        ChartWidget::class,
        StatsOverviewWidget::class,
        NoticeWidget::class,
        DatabaseNotifications::class,
    ];

    /**
     * The bases' methods the browser calls (from their views, their dialogs' `confirm-action` and Livewire's pagination).
     */
    public const array ACTIONS = [
        // tables
        'sortBy',
        'resetSort',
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
        'deleteRecord',
        'confirmEmptyTrash',
        'emptyTrash',
        // forms
        'save',
        'saveAndGo',
        'addRow',
        'removeRow',
        'moveRow',
        'moveRowTo',
        'cloneRow',
        'toggleRow',
        'toggleCheckboxListOptions',
        'searchFormSelect',
        'searchRelated',
        'slugFromTitle',
        'addChildRow',
        'removeChildRow',
        'moveChildRow',
        'addMenuItem',
        'removeMenuItem',
        'moveMenuItem',
        'indentMenuItem',
        'outdentMenuItem',
        'placeMenuItem',
        // a record's dialogs
        'confirmDelete',
        'delete',
        'restore',
        'confirmForceDelete',
        'forceDelete',
        'confirmUnlink',
        'unlink',
        // a relation manager's header actions and dialog
        'runHeaderAction',
        'confirmHeaderAction',
        'runPendingHeaderAction',
        'closeActionModal',
        // the media batch page
        'start',
        'pause',
        'resume',
        'stop',
        'tick',
        // the bell
        'markAsRead',
        'markAsUnread',
        'removeNotification',
        'markAllNotificationsAsRead',
        'clearNotifications',
        'loadMore',
    ];

    /**
     * @var array<class-string, array<string, true>>
     */
    private static array $refused = [];

    /**
     * @throws MethodNotFoundException when the component is (or extends) a base and the method one of a base's that is
     *                                 not an action
     */
    public static function guard(mixed $component, mixed $method): void
    {
        if (is_object($component) && is_string($method) && isset(self::refusedFor($component::class)[$method])) {
            throw new MethodNotFoundException($method);
        }
    }

    /**
     * The public methods the component's bases declare (their traits' included, Livewire's `Component` left to
     * Livewire) that are not actions; none for a component of no base.
     *
     * @param  class-string  $class
     * @return array<string, true>
     */
    private static function refusedFor(string $class): array
    {
        if (isset(self::$refused[$class])) {
            return self::$refused[$class];
        }

        $refused = [];

        foreach (self::BASES as $base) {
            if (! is_a($class, $base, true)) {
                continue;
            }

            foreach ((new ReflectionClass($base))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== Component::class) {
                    $refused[$method->getName()] = true;
                }
            }
        }

        return self::$refused[$class] = array_diff_key($refused, array_flip(self::ACTIONS));
    }
}
