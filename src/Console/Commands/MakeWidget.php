<?php

namespace Hata\Console\Commands;

use Hata\Hata;
use Hata\Resources\Resources;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('hata:widget
    {name : The name of the widget, such as Orders or RecentOrders}
    {--stats : A row of stats (StatsOverviewWidget)}
    {--chart : A chart (ChartWidget)}
    {--table : A table of records (TableWidget)}
    {--notice : A notice (NoticeWidget)}
    {--resource= : Show it over this resource\'s list (its key, such as users) rather than on the dashboard}')]
#[Description('Create a widget in app/Hata/Widgets: a plain one with its view, or stats, a chart, a table or a notice')]
class MakeWidget extends Command
{
    /**
     * The kinds a flag asks for, each with its stub.
     */
    private const array KINDS = [
        'stats' => 'widget-stats.stub',
        'chart' => 'widget-chart.stub',
        'table' => 'widget-table.stub',
        'notice' => 'widget-notice.stub',
    ];

    public function handle(): int
    {
        $name = Str::studly((string) $this->argument('name'));
        $name = Str::endsWith($name, 'Widget') ? Str::beforeLast($name, 'Widget') : $name;

        if ($name === '' || ! preg_match('/^[A-Z][A-Za-z0-9]*\z/', $name)) {
            $this->components->error('The name must be letters and digits, such as Orders or RecentOrders.');

            return self::FAILURE;
        }

        $kinds = array_values(array_filter(array_keys(self::KINDS), fn (string $kind): bool => (bool) $this->option($kind)));

        if (count($kinds) > 1) {
            $this->components->error('Choose one kind: --'.implode(', --', $kinds).' were given together.');

            return self::FAILURE;
        }

        $kind = $kinds[0] ?? null;
        $resource = $this->option('resource');
        $resource = is_string($resource) && $resource !== '' ? $resource : null;

        if ($resource !== null && app(Resources::class)->find($resource) === null) {
            $this->components->error("There is no resource [{$resource}]: give the key of a registered resource, such as users.");

            return self::FAILURE;
        }

        $kebab = Str::kebab($name);
        $class = $name.'Widget';
        $classFile = app_path("Hata/Widgets/{$class}.php");
        $viewFile = $kind === null ? resource_path("views/hata/widgets/{$kebab}.blade.php") : null;

        foreach (array_filter([$classFile, $viewFile]) as $file) {
            if (file_exists($file)) {
                $this->components->error("{$this->relative($file)} already exists. Nothing was changed.");

                return self::FAILURE;
            }
        }

        $model = Hata::userModel();
        $replace = [
            '{{ class }}' => $class,
            '{{ title }}' => ucfirst(strtolower(Str::headline($name))),
            '{{ view }}' => $kebab,
            '{{ model }}' => ltrim($model, '\\'),
            '{{ column }}' => 'name',
        ];

        $this->write($classFile, strtr($this->stub($kind === null ? 'widget.stub' : self::KINDS[$kind]), $replace));

        if ($viewFile !== null) {
            $this->write($viewFile, strtr($this->stub('widget-view.stub'), $replace));
        }

        $this->components->info("Widget [{$kebab}] created.");

        foreach (array_filter([$classFile, $viewFile]) as $file) {
            $this->components->twoColumnDetail($this->relative($file), 'created');
        }

        $fqcn = "\\App\\Hata\\Widgets\\{$class}::class";

        if ($resource !== null) {
            $definition = app(Resources::class)->get($resource);
            $resourceClass = $definition::class;
            $this->components->warn("Hata did not edit your resource. Return it from {$resourceClass}::getHeaderWidgets():");
            $this->line("    return [{$fqcn}];");
            $this->line("Or, from HataProvider::boot(): Hata::widgets('{$definition->target()}')->add(\\Hata\\Widgets\\WidgetEntry::make({$fqcn}));");
        } else {
            $this->components->warn('Hata did not edit your provider. Add this to HataProvider::boot():');
            $this->line("    Hata::dashboard()->add({$fqcn});");
            $this->line('    use Hata\Hata;');
        }

        return self::SUCCESS;
    }

    private function write(string $path, string $contents): void
    {
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, $contents);
    }

    private function stub(string $name): string
    {
        return (string) file_get_contents(Hata::path('stubs/'.$name));
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
