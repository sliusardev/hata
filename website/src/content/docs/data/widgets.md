---
title: "Widgets and dashboards"
description: Stats, charts, tables and notices on the dashboard and on every admin screen, and the site's own admin CSS.
---

A widget is a card in the admin: a row of numbers, a chart, a short table, a notice, or anything you draw in a view of
your own. Widgets sit on the **dashboard** (the admin's home, `/admin`) and **over or under any other admin screen**:
a resource's list, its create and edit pages, a content type, a Hata page, the settings. Hata ships four ready kinds
with [Filament](https://filamentphp.com)'s names, so you write a small class and return your data:

| Kind | Class | For |
|---|---|---|
| Stats | `Hata\Widgets\StatsOverviewWidget` | a few numbers, each with a line under it and a small trend line |
| Chart | `Hata\Widgets\ChartWidget` | a Chart.js chart: line, bar, pie, doughnut, polar area, radar, scatter, bubble |
| Table | `Hata\Widgets\TableWidget` | the latest few records, with links and actions |
| Notice | `Hata\Widgets\NoticeWidget` | a message with links, which an editor may close |
| Your own | `Hata\Widgets\Widget` | a card whose content is your Blade view |

This guide builds the widgets of a site that takes quote requests (a `QuoteRequest` model with `name`, `phone`,
`status` and `created_at`, shown in the admin by a `QuoteRequestResource`; see
[Your own data](/hata/data/resources-and-pages/)). The full reference is [Widgets](/hata/reference/widgets/).

## 1. Write one with `hata:widget`

```bash
php artisan hata:widget RequestStats --stats      # or --chart, --table, --notice; none for a plain one with a view
```

It writes `app/Hata/Widgets/RequestStatsWidget.php` (a plain widget also gets
`resources/views/hata/widgets/request-stats.blade.php`), never over a file you have, and prints the line that lists
it. It does not edit your provider:

```php
// app/Providers/HataProvider.php → boot()
Hata::dashboard()->add(\App\Hata\Widgets\RequestStatsWidget::class);
```

With `--resource=quote-requests` it prints the lines that put it over that resource's list instead (section 8).

Every widget class shares a few properties:

```php
protected ?string $heading = 'Requests';      // the card's title: text or a translation key; none by default
protected ?string $description = null;        // a line under it
protected int|string|array $columnSpan = 1;   // 1 to 12, 'full', or ['md' => 2, 'xl' => 1]
protected static ?int $sort = 30;             // its place in the list (100 by default)
protected ?string $pollingInterval = null;    // '30s' to refresh itself; never by default

public static function canView(): bool        // who sees it; asked on every request of the widget
{
    return auth()->user()?->can('quote-requests.view') ?? false;
}
```

Widgets load **lazily**: the page shows at once with a skeleton of each card, and every widget of the page then loads
in **one** extra request. `canView()` is asked again on each of the widget's own requests (a refused one answers 403),
so put the permission check there, not only where you list the widget.

## 2. Stats

```php
namespace App\Hata\Widgets;

use App\Models\QuoteRequest;
use Hata\Widgets\StatsOverviewWidget;
use Hata\Widgets\StatsOverviewWidget\Stat;

class RequestStatsWidget extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 30;

    public static function canView(): bool
    {
        return auth()->user()?->can('quote-requests.view') ?? false;
    }

    protected function getStats(): array
    {
        $days = (int) ($this->pageFilters['period'] ?? 7);   // the dashboard's filter (section 5), if it has one
        $since = now()->subDays($days - 1)->startOfDay();

        // one query for the counts, one for the trend: never one query per stat
        $counts = QuoteRequest::query()->where('created_at', '>=', $since)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $perDay = QuoteRequest::query()->where('created_at', '>=', $since)
            ->selectRaw('date(created_at) as day, count(*) as total')->groupBy('day')->orderBy('day')->pluck('total')->all();

        $list = \Hata\Hata::resources()->get('quote-requests')->getUrl();

        return [
            Stat::make('New requests', $counts['new'] ?? 0)
                ->description("in the last {$days} days")
                ->icon('inbox')
                ->chart($perDay)
                ->color('primary')
                ->url($list),
            Stat::make('Answered', $counts['answered'] ?? 0)
                ->descriptionIcon('check-circle', 'before')
                ->description('replied by phone or email')
                ->color('success'),
            Stat::make('Waiting', $counts['waiting'] ?? 0)
                ->description('not answered yet')
                ->color(($counts['waiting'] ?? 0) > 0 ? 'warning' : 'gray'),
        ];
    }
}
```

- Colours are `primary` (your colour scheme's accent), `success`, `danger`, `warning`, `info` and `gray`.
- The small trend line (`chart()`) is drawn by the server as SVG, so a page of stats loads no chart script.
- Up to three tiles share a row (four for four), and they follow the card's width, not the window's.

## 3. A chart with a filter

```php
namespace App\Hata\Widgets;

use App\Models\QuoteRequest;
use Hata\Support\RawJs;
use Hata\Widgets\ChartWidget;

class RequestsChartWidget extends ChartWidget
{
    protected ?string $heading = 'Requests per day';

    protected int|string|array $columnSpan = ['md' => 2, 'xl' => 2];

    protected ?string $maxHeight = '280px';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getFilters(): ?array
    {
        return ['7' => 'Last 7 days', '30' => 'Last 30 days'];   // a select in the card's header; $this->filter holds the key
    }

    protected function getData(): array
    {
        $days = (int) $this->filter;
        $counts = QuoteRequest::query()
            ->where('created_at', '>=', now()->subDays($days - 1)->startOfDay())
            ->selectRaw('date(created_at) as day, count(*) as total')
            ->groupBy('day')->pluck('total', 'day');

        $labels = [];
        $data = [];

        foreach (range($days - 1, 0) as $ago) {
            $day = now()->subDays($ago);
            $labels[] = $day->format('d.m');
            $data[] = (int) ($counts[$day->toDateString()] ?? 0);
        }

        return ['labels' => $labels, 'datasets' => [['label' => 'Requests', 'data' => $data, 'fill' => true]]];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => false]],
            'scales' => ['y' => ['ticks' => ['precision' => 0, 'callback' => RawJs::make('(value) => value + " req."')]]],
        ];
    }
}
```

- `getData()` and `getOptions()` are Chart.js's own `data` and `options`. Datasets without colours take your accent and
  a palette of twelve colours, light and dark; category labels stay level; animation stops for visitors who ask the
  system for reduced motion.
- When the filter changes, the chart updates in place.
- `RawJs` passes a JavaScript function (here a tick label). It is your own code: never put a visitor's text in it. A
  chart without `RawJs` is plain JSON; one with it needs `eval` in the browser, so a strict Content Security Policy
  would stop it.
- Chart.js (about 69 kB gzipped) loads only on a page that draws a chart.

## 4. A table with a row action

```php
namespace App\Hata\Widgets;

use App\Models\QuoteRequest;
use Hata\Hata;
use Hata\Actions\Action;
use Hata\Tables\Columns\TextColumn;
use Hata\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LatestRequestsWidget extends TableWidget
{
    public static string $model = QuoteRequest::class;

    protected ?string $heading = 'Latest requests';

    public static function canView(): bool
    {
        return auth()->user()?->can('quote-requests.view') ?? false;
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->label('Name'),
            TextColumn::make('phone')->label('Phone'),
            TextColumn::make('status')->label('Status')->badge(),
            TextColumn::make('created_at')->label('Received')->date()->sortable(),
        ];
    }

    public function getEloquentQuery(): Builder
    {
        return QuoteRequest::query()->where('status', '!=', 'archived');
    }

    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function getRecordUrl(Model $record): ?string
    {
        return Hata::resources()->get('quote-requests')->getUrl('edit', ['record' => $record]);
    }

    public function recordActions(): array
    {
        return [
            Action::make('answered')->label('Mark answered')->icon('check')
                ->requiresConfirmation()
                ->authorize('quote-requests.edit')
                ->hidden(fn (Model $record): bool => $record->status === 'answered')
                ->action(fn (Model $record) => $record->update(['status' => 'answered'])),
        ];
    }
}
```

- Five rows per page by default (`perPage()`); `perPage(): int|false` returning `false` shows every row of the query
  in one query with no count: then give the query a `limit()`.
- An action runs only for a record of `getEloquentQuery()`, only for a user who sees the widget and the action.
- A table widget has no search, filters bar or checkboxes: it is a short list in a card.
- Give every column a `label()`: without one it is named from the attribute ("Created At").

## 5. A notice

```php
namespace App\Hata\Widgets;

use Hata\Widgets\NoticeWidget;
use Hata\Actions\Action;

class PriceListNoticeWidget extends NoticeWidget
{
    protected ?string $heading = 'New price list';

    protected ?string $message = 'The prices for 2027 are in. Check the equipment you show on the site.';

    protected string $color = 'warning';          // info, success, warning, danger or gray

    protected bool $isDismissible = true;

    public function getActions(): array
    {
        return [
            Action::make('equipment')->label('Open equipment')->url(\Hata\Hata::resources()->get('equipment')->getUrl()),
            Action::make('prices')->label('Price list (PDF)')->url('/files/prices-2027.pdf', shouldOpenInNewTab: true)->icon('arrow-down-tray'),
        ];
    }
}
```

A notice is drawn with the page (it costs nothing), across the whole row, as a coloured callout. Its close button is
remembered by the browser: no query, nothing on the server; change the heading or the message and it shows again. An
empty message draws nothing, and its grid cell takes no room, so `getMessage()` may return `''` when there is nothing
to say.

## 6. A widget with a view of its own

```php
namespace App\Hata\Widgets;

use Hata\Widgets\Widget;
use Illuminate\Contracts\View\View;

class EquipmentSummaryWidget extends Widget
{
    protected ?string $heading = 'At a glance';

    public function icon(): ?string
    {
        return 'information-circle';
    }

    protected function body(): View
    {
        // on an edit page $this->record is the record being edited
        return view('hata.widgets.equipment-summary', [
            'equipment' => $this->record,
            'requests' => $this->record?->quoteRequests()->count() ?? 0,
        ]);
    }
}
```

```blade
{{-- resources/views/hata/widgets/equipment-summary.blade.php --}}
<div class="grid grid-cols-2 gap-4">
    <div>
        <flux:text>Asked about</flux:text>
        <flux:heading size="xl">{{ $requests }} times</flux:heading>
    </div>
    <div>
        <flux:text>Category</flux:text>
        <flux:heading size="xl">{{ $equipment?->category?->name ?? '—' }}</flux:heading>
    </div>
</div>
```

Do every query in `body()`: it runs after the page is drawn. If it throws, the card says "This widget could not be
loaded" and the error is logged (in `local` you see the exception). Use Flux and Tailwind classes; for classes Hata's
own CSS lacks, see section 10.

## 7. The dashboard, with a filter

The dashboard is a page, `Hata\Pages\Dashboard`. It lists the widgets added with `Hata::dashboard()` (Hata's
"Content" and "Recent changes" among them) in a grid of 2 columns from tablets and 3 on wide screens. To give it a
filters bar, replace it with a subclass that keeps the key `dashboard`:

```php
namespace App\Hata\Pages;

use Hata\Forms\Components\Select;
use Hata\Pages\Dashboard as HataDashboard;

class Dashboard extends HataDashboard
{
    public function filtersForm(): array
    {
        return [
            Select::make('period')->label('Period')
                ->options(['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days'])
                ->default('7'),
        ];
    }

    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 4];
    }
}
```

```php
// config/hata.php
'pages' => [
    \App\Hata\Pages\Dashboard::class,
],
```

Every widget on it reads the filters as `$this->pageFilters` (the stats in section 2 read `period`). A change
redraws the widgets at once; the choice is kept in the session, and a kept value that is no longer an option falls
back to the field's default. A lazy widget is re-mounted on a change and loses its own state (a chart's own filter,
a table widget's sort and page); a widget that reads no filters sets `protected static bool $reactsToFilters = false`
and is left alone (notices do this already; a notice of yours that reads `$pageFilters` sets it back to `true`).
Filters are plain fields (`Select`, `DatePicker`, `TextInput`, `CheckboxList`); files,
rows and rich text are refused.

A **second dashboard** is a subclass with a key of its own: a page with its own address (`/admin/sales`), menu item
and permission (`sales.view`), whose `getWidgets()` returns its widgets:

```php
class SalesDashboard extends HataDashboard
{
    public function key(): string
    {
        return 'sales';
    }

    public function getWidgets(): array
    {
        return [RequestStatsWidget::class, RequestsChartWidget::class, LatestRequestsWidget::class];
    }
}
```

List it in `config/hata.php` → `pages` too, give it a label in `lang/<locale>/hata_pages.php` (`'sales' => ['label'
=> 'Sales']`), run `php artisan hata:permissions-sync` and grant `sales.view` to the roles that need it.

To hide one of Hata's dashboard widgets: `Hata::dashboard()->remove('recent-changes')`.

## 8. Widgets over a list and on an edit page

A resource lists its own, with Filament's names:

```php
class QuoteRequestResource extends Resource
{
    public function getHeaderWidgets(): array        // over the list
    {
        return [RequestStatsWidget::class];
    }
}

class EquipmentResource extends Resource
{
    public function getRecordHeaderWidgets(): array  // over the edit page (getRecordFooterWidgets() under it)
    {
        return [EquipmentSummaryWidget::class];
    }
}
```

- Over a list, each widget gets the list's active filters as `$this->tableFilters` (`['status' => 'new']`), so a stat
  can count what the list shows.
- On an edit page (`getRecordHeaderWidgets()`, `getRecordFooterWidgets()`) each widget gets the record as
  `$this->record`. The widgets sit outside the record's form, so nothing in them is saved with it.
- The create page has its own (`getCreateHeaderWidgets()`, `getCreateFooterWidgets()`), with no record.
- A Hata page has `getHeaderWidgets()` and `getFooterWidgets()` too, whatever its view.
- `getHeaderWidgetsColumns()` and `getFooterWidgetsColumns()` set the grid (2 by default).

A screen with no widgets costs exactly what it did before.

## 9. Widgets on screens you do not own

From your provider (or a module's), aim widgets at any screen with `Hata::widgets()`:

```php
use Hata\Hata;
use Hata\Widgets\WidgetEntry;

// app/Providers/HataProvider.php → boot()
Hata::widgets('resources.users')->add(WidgetEntry::make(\App\Hata\Widgets\SignupsWidget::class));
Hata::widgets('content.posts')->add(WidgetEntry::make(\App\Hata\Widgets\RequestsChartWidget::class)->footer());
Hata::widgets('pages.site-settings')->add(WidgetEntry::make(\App\Hata\Widgets\PriceListNoticeWidget::class)->footer());
```

The targets: `resources.<key>` (a list; `resources.*` for every one), `resources.<key>.create`,
`resources.<key>.record`; `content.<type>`, `content.<type>.create`, `content.<type>.record` (`content.*` for every
content list); `pages.<key>` (any page: `pages.site-settings`, `pages.maintenance-logs`, `pages.profile`, …) and
`pages.theme-settings`. `->footer()` puts it under the content. `php artisan hata:admin` lists what each target got.

The dashboard is not a target: add its widgets with `Hata::dashboard()`.

## 10. Your own classes in the admin

Hata's admin CSS is built by Hata, from Hata's views, so it has only the Tailwind classes Hata uses. A class in your
widget's view that Hata never uses (`grid-cols-5`, `aspect-video`) would do nothing. That is what
`resources/css/admin.css` is for. `php artisan hata:install` writes it, adds it to `vite.config.js` and registers it in
`HataProvider` (a site installed before v0.27.0 runs `hata:install` again and adds the printed provider line):

```css
/* resources/css/admin.css */
@import 'tailwindcss/theme' theme(reference);
@import '../../vendor/sliusardev/hata/resources/theme-tokens.css' theme(reference);
@import 'tailwindcss/utilities' layer(components) source(none);

@source '../../app/Hata';
@source '../views/hata';
@source '../views/vendor/hata';

@custom-variant dark (&:where(.dark, .dark *));
```

```php
// app/Providers/HataProvider.php → boot()
Hata::assets()->add('build', ['resources/css/admin.css']);
```

Then build it: `npm run build` (or `npm run dev` while you work). Until it is built the admin works without your
classes.

Why it looks like this:

- **Only utilities.** Hata's CSS already has Tailwind's base and theme; a second copy would reset Hata's styles. The
  theme is a *reference*: your classes know its colours and sizes, and Hata's own (`bg-accent`,
  `text-accent-content`, `bg-sidebar`), without printing them again.
- **Below Hata's classes.** Your utilities sit in the `components` layer, under Hata's: they never reorder Hata's own
  responsive classes (a plain build would print `hidden` after Hata's `md:flex` and break the sidebar). The one cost:
  on one element, a Hata class wins over a conflicting one of yours, so style your own elements.
- **Only your admin code** is scanned: `app/Hata`, `resources/views/hata` and your overrides of Hata's views. Admin
  views elsewhere need an `@source` line of their own.
- `dark:` follows the admin's light and dark switch.

**A panel of your own** gets the same file for itself: `php artisan hata:panel Partners` writes
`resources/css/panels/partners.css`, adds it to `vite.config.js` and registers it with `->viteTheme(...)` in the
panel's provider, so its classes and its look (`:root { --color-accent: #0f766e; }`) apply on that panel only. The
provider can also give the panel its own font, favicon, and keep it always light:

```php
return $panel
    ->id('partners')
    ->viteTheme('resources/css/panels/partners.css')
    ->font('Inter')                     // from Bunny Fonts; font('Inter', '/fonts/inter.css') for your own file
    ->favicon(asset('partners.svg'))
    ->darkMode(false);
```

A panel made before v0.32.0 adds the CSS file (a copy of Hata's `stubs/panel-css.stub`), its Vite input and the
`viteTheme()` line by hand.

## What it costs

- The dashboard's own request runs no query of Hata's; every lazy widget then loads in one bundled request.
- A widget costs its own queries: keep them constant (one grouped query, not one per row or per stat).
- No widget polls unless you set `$pollingInterval`.
- A screen without widgets is unchanged; Chart.js loads only where a chart is drawn; notices cost nothing.
