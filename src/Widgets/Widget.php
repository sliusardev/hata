<?php

namespace Hata\Widgets;

use Closure;
use Hata\Support\Translation\VendorTranslations;
use Hata\Widgets\Concerns\AuthorizesWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use Throwable;

/**
 * The base of a widget, with Filament's names: a Livewire component drawn in a card of a widget grid (the
 * dashboard's, `Hata\Widgets\WidgetGrid`). A subclass gives `$heading` (or `getHeading()`) and `body()`; the card
 * frame, the lazy placeholder of the card's shape and the error card are this class's. Widgets load lazily, all of
 * a grid's in one bundled request (`$isLazy`), so `body()` (where all data work belongs) never delays the page.
 *
 * Where it is listed by its class (`DashboardWidget::make()`), its key, `$sort`, `$columnSpan` and `canView()` are
 * read from the class. Every request of the widget, its first render and each Livewire update, is refused (403) when
 * `canView()` says no (`AuthorizesWidget`): a Livewire request can name any component. It polls only when it sets
 * `$pollingInterval` (Filament polls every 5 s by default; an open dashboard tab must not hit the server unasked).
 *
 * The grid passes it `$pageFilters` (the dashboard's filters form state, reactive: a changed filter re-renders the
 * widget), `$record` (the record of an edit page it sits on) and `$tableFilters` (the filters of a list it sits on).
 */
abstract class Widget extends Component
{
    use AuthorizesWidget;

    /**
     * The card's title: a translation key or text; null for none.
     */
    protected ?string $heading = null;

    /**
     * A line under the heading: a translation key or text; null for none.
     */
    protected ?string $description = null;

    /**
     * The widget's order where it is listed by its class; null for 100.
     */
    protected static ?int $sort = null;

    /**
     * The columns of the grid the widget takes: 1 to 12, `'full'`, or per breakpoint (`['md' => 2, 'xl' => 1]`;
     * `sm`, `md`, `lg`, `xl`, `2xl`). Below the grid's first breakpoint every widget takes the whole row.
     *
     * @var int|string|array<string, int|string>
     */
    protected int|string|array $columnSpan = 1;

    /**
     * How often the widget re-renders itself (`'10s'`, `'500ms'`); null (the default) never.
     */
    protected ?string $pollingInterval = null;

    /**
     * Whether the widget loads after the page, in the grid's one bundled request; false renders it in the page's own
     * request.
     */
    protected static bool $isLazy = true;

    /**
     * Whether the widget reads the page's or the list's filters (`$pageFilters`, `$tableFilters`); false tells it none,
     * so a filter change neither re-renders it nor (when lazy) re-mounts it with a fresh state.
     */
    protected static bool $reactsToFilters = true;

    /**
     * The dashboard's filters form state (Filament's `InteractsWithPageFilters`), by field name.
     *
     * @var array<string, mixed>
     */
    #[Reactive]
    public array $pageFilters = [];

    /**
     * The record of the edit page the widget sits on; null elsewhere.
     */
    public ?Model $record = null;

    /**
     * The filters of the list the widget sits on, by filter key.
     *
     * @var array<string, mixed>
     */
    #[Reactive]
    public array $tableFilters = [];

    /**
     * The widget's key where it is listed by its class (`DashboardWidget::make()`, `WidgetEntry::make()`) and its table
     * widget's target (`widgets.<key>`): the class name without `Widget`, in kebab case (`LatestOrdersWidget` →
     * `latest-orders`).
     */
    public static function key(): string
    {
        $key = Str::kebab(Str::beforeLast(class_basename(static::class), 'Widget'));

        return $key === '' ? Str::kebab(class_basename(static::class)) : $key;
    }

    /**
     * The card's title, translated. Keep it cheap: the placeholder and the listing call it.
     */
    public function getHeading(): ?string
    {
        return $this->heading === null ? null : VendorTranslations::label($this->heading);
    }

    /**
     * The line under the heading, translated.
     */
    public function getDescription(): ?string
    {
        return $this->description === null ? null : VendorTranslations::label($this->description);
    }

    /**
     * A Flux icon shown next to the heading, or null for none (Hata's own; Filament's widgets have none). Keep it a
     * constant: the placeholder calls it too.
     */
    public function icon(): ?string
    {
        return null;
    }

    /**
     * Whether the signed-in user sees the widget; true by default. Called when the widget is listed and on each of its
     * requests, so it must stay cheap (a permission check, no query).
     */
    public static function canView(): bool
    {
        return true;
    }

    public static function getSort(): int
    {
        return static::$sort ?? 100;
    }

    /**
     * @return int|string|array<string, int|string>
     */
    public function getColumnSpan(): int|string|array
    {
        return $this->columnSpan;
    }

    public function getPollingInterval(): ?string
    {
        return $this->pollingInterval;
    }

    public static function isLazy(): bool
    {
        return static::$isLazy;
    }

    public static function reactsToFilters(): bool
    {
        return static::$reactsToFilters;
    }

    /**
     * The widget's content, without the card: all of the widget's data work happens here, so a failure of it is caught
     * by `render()`. The view itself is rendered inside the card by Livewire (where `$this` is the widget), so a mistake
     * in its markup is not turned into the error card.
     */
    abstract protected function body(): View;

    /**
     * What sits at the end of the card's heading row (a chart's filter), or null for nothing. Rendered with the body,
     * never in the placeholder.
     */
    protected function headerControls(): ?View
    {
        return null;
    }

    public function render(): View
    {
        $controls = null;

        try {
            $content = $this->body();
            $controls = $this->headerControls();
            $failed = false;
        } catch (Throwable $exception) {
            if (app()->environment('local', 'testing')) {
                throw $exception;
            }

            Log::warning('The widget ['.static::class.'] failed: '.$exception->getMessage(), ['exception' => $exception]);
            $content = null;
            $failed = true;
        }

        return view('hata::components.admin.widget-card', [
            'heading' => $this->safely($this->getHeading(...), 'heading'),
            'description' => $this->safely($this->getDescription(...), 'description'),
            'icon' => $this->icon(),
            'content' => $content,
            'controls' => $controls,
            'failed' => $failed,
            'poll' => $this->safely($this->pollModifier(...), 'polling interval'),
        ]);
    }

    /**
     * The card's shape while the widget loads; it never polls.
     */
    public function placeholder(): string
    {
        return view('hata::components.admin.widget-card', [
            'heading' => $this->safely($this->getHeading(...), 'heading'),
            'description' => $this->safely($this->getDescription(...), 'description'),
            'icon' => $this->icon(),
            'loading' => true,
        ])->render();
    }

    /**
     * The `wire:poll` modifier of `getPollingInterval()` (`10s`), or null.
     *
     * @throws InvalidArgumentException when the interval is not a number of seconds or milliseconds
     */
    private function pollModifier(): ?string
    {
        $interval = $this->getPollingInterval();

        if ($interval === null) {
            return null;
        }

        if (preg_match('/\A[1-9]\d*(ms|s)\z/', $interval) !== 1) {
            throw new InvalidArgumentException('The widget ['.static::class."] polls every [{$interval}]: give seconds or milliseconds ('10s', '500ms').");
        }

        return $interval;
    }

    /**
     * A line of the card (its heading, its description, its polling interval): one that throws must not blank the whole
     * dashboard (the placeholders of every widget are rendered in the dashboard's own request), so outside local and
     * testing it is left out and logged.
     *
     * @param  Closure(): ?string  $read
     */
    private function safely(Closure $read, string $what): ?string
    {
        try {
            return $read();
        } catch (Throwable $exception) {
            if (app()->environment('local', 'testing')) {
                throw $exception;
            }

            Log::warning('The widget ['.static::class."] {$what} failed: ".$exception->getMessage(), ['exception' => $exception]);

            return null;
        }
    }
}
