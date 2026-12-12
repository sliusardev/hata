<?php

namespace Hata\Console\Commands;

use Hata\Support\Pages\PageGenerator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

#[Signature('hata:page
    {name : The name of the page, such as Reports or SalesSummary}
    {--cluster= : The cluster the page is a tab of, such as Reports (app/Hata/Clusters/ReportsCluster) or a class name}')]
#[Description('Create a page of the admin (a report, a tool): its class, its config entry and its language lines')]
class MakePage extends Command
{
    public function handle(PageGenerator $generator): int
    {
        if ($this->laravel->configurationIsCached()) {
            $this->components->error('The config is cached, so the pages of config/hata.php may not be the registered ones. Run `php artisan config:clear` first.');

            return self::FAILURE;
        }

        try {
            $page = $generator->generate((string) $this->argument('name'), $this->option('cluster') !== null ? (string) $this->option('cluster') : null);
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->components->error('Nothing was changed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Page [{$page->key}] created at /".config('hata.panel.path')."/{$page->path}.");
        $this->components->twoColumnDetail($this->relative($page->classFile), 'created');

        foreach ($page->created as $file) {
            $this->components->twoColumnDetail($this->relative($file), basename($file) === 'hata.php' ? 'published' : 'created');
        }

        foreach (array_diff($page->updated, $page->created) as $file) {
            $this->components->twoColumnDetail($this->relative($file), 'updated');
        }

        foreach ($page->manual as $manual) {
            $this->components->warn("Could not update {$this->relative($manual['file'])}. Add these lines by hand:");
            $this->line($manual['lines']);
        }

        $this->components->bulletList([
            'Translate the new lines in lang/*/hata_pages.php and lang/*/hata_permissions.php (they are in English).',
            'Where the config is cached (a production server), rebuild the cache when you deploy (`php artisan optimize`).',
            "Run `php artisan hata:permissions-sync`, then give the {$page->key}.view permission to roles (Admin → Roles).",
        ]);

        return self::SUCCESS;
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
