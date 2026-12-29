<?php

namespace Hata\Console\Commands;

use Closure;
use Hata\Actions\ActionPlace;
use Hata\Actions\Registry\ActionRegistries;
use Hata\Hata;
use Hata\Panels\Plugin;
use Hata\Resources\Resource;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Support\Admin\Forms\FormCards;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilters;
use Hata\Support\Admin\Lists\TableTabs;
use Hata\Support\Admin\PageWidgets;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Admin\Registry\TargetedRegistry;
use Hata\Support\PublicSite\PublicHooks;
use Hata\Support\PublicSite\PublicMetaHooks;
use Hata\Support\PublicSite\PublicViewData;
use Illuminate\Console\Command;

/**
 * Lists what the admin registries hold, so a developer sees what a site or module changed.
 */
class AdminRegistriesCommand extends Command
{
    protected $signature = 'hata:admin';

    protected $description = 'List the plugins of each panel, the admin menu, top bar, dashboard widgets, pages, list columns, filters and actions, form cards, page widgets, the public sources, channels, payment providers, features, trackers, global fields, view data and head hooks, and what each resource gets';

    public function handle(): int
    {
        $this->showPlugins();
        $this->show('Admin menu', Hata::menu());
        $this->show('Top bar', Hata::topbar());
        $this->show('Dashboard widgets', Hata::dashboard());
        $this->show('Pages', Hata::pages());

        // The resources' public source joins the sources when the resources' registry is built.
        app(Resources::class);
        $this->show('Public sources', Hata::publicSources());

        $this->show('Channels', Hata::channels());
        $this->show('Payment providers', Hata::payments());
        $this->show('Features', Hata::features());
        $this->show('Trackers', Hata::trackers());
        $this->show('Global fields', Hata::globalFields());

        foreach ($this->targetedRegistries() as $title => $registry) {
            $this->showTargets($title, $registry);
        }

        $this->showResources();

        return self::SUCCESS;
    }

    /**
     * The plugins of each panel that has any, with their classes.
     */
    private function showPlugins(): void
    {
        foreach (Hata::panels()->all() as $id => $panel) {
            if ($panel->getPlugins() === []) {
                continue;
            }

            $this->newLine();
            $this->components->info("Plugins of the panel [{$id}]");
            $this->table(['Id', 'Class'], array_map(fn (Plugin $plugin): array => [$plugin->getId(), $plugin::class], array_values($panel->getPlugins())));
        }
    }

    /**
     * The registries whose entries are aimed at a target (a list, a form, the public pages of a type or a resource), by
     * the title of their tables.
     *
     * @return array<string, TargetedRegistry<*>>
     */
    private function targetedRegistries(): array
    {
        return [
            'List columns' => app(TableColumns::class),
            'List filters' => app(TableFilters::class),
            'List tabs' => app(TableTabs::class),
            'Record actions' => app(ActionRegistries::class)->for(ActionPlace::Record),
            'Bulk actions' => app(ActionRegistries::class)->for(ActionPlace::Bulk),
            'Toolbar actions' => app(ActionRegistries::class)->for(ActionPlace::Toolbar),
            'Header actions' => app(ActionRegistries::class)->for(ActionPlace::Header),
            'Form actions' => app(ActionRegistries::class)->for(ActionPlace::Form),
            'Form cards' => app(FormCards::class),
            'Page widgets' => app(PageWidgets::class),
            'Public view data' => app(PublicViewData::class),
            'Public head' => app(PublicMetaHooks::class),
        ];
    }

    /**
     * Each registered resource with the pages it replaces (`Resource::getPages()`, a line each) and what its list and
     * form resolve (`resources.*` and its own target), and, for a resource with public pages, its public view data and
     * head hooks: a table per registry that holds something for it, or one line when none does.
     */
    private function showResources(): void
    {
        $registered = app(Resources::class);
        // a content type's targets are shown with content's
        $resources = array_filter($registered->all(), fn (Resource $resource): bool => $resource->kind() !== ResourceKind::Content);

        if ($resources === []) {
            return;
        }

        $this->newLine();
        $this->components->info('Resources');

        foreach ($resources as $key => $resource) {
            $shown = false;

            foreach ($resource->getPages() as $page => $component) {
                $this->line($component === false ? "{$key}: no {$page} page" : "{$key}: the {$page} page is replaced by [{$component}]");
            }

            $public = $registered->address($resource) !== null;

            foreach ($this->targetedRegistries() as $title => $registry) {
                // The public pages' hooks only for a resource that has public pages.
                if (! $public && $registry instanceof PublicHooks) {
                    continue;
                }

                $resolved = $registry->resolve("resources.{$key}");

                if (array_filter($resolved->inspect()) === []) {
                    continue;
                }

                $this->show("{$title} [resources.{$key}]", $resolved);
                $shown = true;
            }

            if (! $shown) {
                $this->line("{$key}: nothing registered");
            }
        }
    }

    /**
     * One table per target that received a call (`resources.users`, `content.*`, `content.posts`, `resources.*`, ...): the
     * entries that target's list or form resolves, Hata's own included. A registered resource's own target is left
     * to the Resources block.
     *
     * @param  TargetedRegistry<*>  $registry
     */
    private function showTargets(string $title, TargetedRegistry $registry): void
    {
        $resources = app(Resources::class);

        foreach ($registry->targets() as $target) {
            if (str_starts_with($target, 'resources.') && $resources->find(substr($target, 10)) !== null) {
                continue;
            }

            $this->show("{$title} [{$target}]", $registry->resolve($target));
        }
    }

    /**
     * @template TEntry of Entry
     *
     * @param  Registry<TEntry>  $registry
     */
    private function show(string $title, Registry $registry): void
    {
        $report = $registry->inspect();

        $this->newLine();
        $this->components->info($title);

        $this->table(
            ['Key', 'Order', 'Permission', 'What'],
            array_map(fn (Entry $entry): array => [
                $entry->key,
                $entry->order,
                $entry->permission instanceof Closure ? 'closure' : ($entry->permission ?? 'everyone'),
                $registry->describe($entry),
            ], $report['entries']),
        );

        if ($report['unmatched'] !== []) {
            $this->line('Unmatched: '.implode(', ', $report['unmatched']));
        }

        foreach ($report['unchanged'] as $key => $problem) {
            $this->line("Unchanged: [{$key}] {$problem}");
        }

        if ($report['problems'] !== []) {
            $this->line('Left out:');

            foreach ($report['problems'] as $key => $problem) {
                $this->line("  [{$key}] {$problem}");
            }
        }
    }
}
