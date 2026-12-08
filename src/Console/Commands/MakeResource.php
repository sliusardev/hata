<?php

namespace Hata\Console\Commands;

use Hata\Support\Resources\ResourceGenerator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

#[Signature('hata:resource
    {name : The name of the model, such as Equipment or QuoteRequest}
    {--model= : The model class (by default the name in App\\Models)}
    {--migration : Write the model and a migration of its table too}')]
#[Description('Create a resource (an admin list and form over a model): its class, its config entry and its language lines')]
class MakeResource extends Command
{
    public function handle(ResourceGenerator $generator): int
    {
        if ($this->laravel->configurationIsCached()) {
            $this->components->error('The config is cached, so the resources of config/hata.php may not be the registered ones. Run `php artisan config:clear` first.');

            return self::FAILURE;
        }

        $withMigration = (bool) $this->option('migration');

        try {
            $resource = $generator->generate(
                (string) $this->argument('name'),
                $this->option('model') ?: null,
                $withMigration,
            );
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->components->error('Nothing was changed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Resource [{$resource->key}] created for the model [{$resource->model}].");
        $this->components->twoColumnDetail($this->relative($resource->classFile), 'created');

        foreach ($resource->created as $file) {
            $this->components->twoColumnDetail($this->relative($file), basename($file) === 'hata.php' ? 'published' : 'created');
        }

        foreach (array_diff($resource->updated, $resource->created) as $file) {
            $this->components->twoColumnDetail($this->relative($file), 'updated');
        }

        if ($resource->skipped !== []) {
            $this->components->warn('These columns were left out of the form and the list; add them by hand if they belong there:');
            $this->components->bulletList(array_map(
                fn (string $column, string $reason): string => "{$column} ({$reason})",
                array_keys($resource->skipped),
                $resource->skipped,
            ));
            $this->newLine();
        }

        foreach ($resource->manual as $manual) {
            $this->components->warn("Could not update {$this->relative($manual['file'])}. Add these lines by hand:");
            $this->line($manual['lines']);
        }

        $this->components->bulletList(array_filter([
            'Translate the new lines in lang/*/hata_resources.php and lang/*/hata_permissions.php (they are in English).',
            $withMigration ? 'Add the columns the model needs to its migration and to the resource, then run `php artisan migrate`.' : null,
            'Where the config is cached (a production server), rebuild the cache when you deploy (`php artisan optimize`).',
            "Run `php artisan hata:permissions-sync`, then give the {$resource->key}.* permissions to roles (Admin → Roles).",
        ]));

        return self::SUCCESS;
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
