<?php

namespace Hata\Console\Commands;

use Hata\Support\Content\ContentTypeGenerator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

#[Signature('hata:content-type
    {name : The plural name of the type, such as Posts or CaseStudies}
    {--key= : The stored type, admin address segment and permission group (the name in kebab case by default)}
    {--base= : The first segment of the public address (the key by default)}
    {--tree : Records form a tree, like pages}
    {--block : A block type: records drawn in the positions of a theme, with no public address (no --base or --tree)}
    {--icon=document-text : The icon of the type in the admin menu}')]
#[Description('Create a content type or a block type: its class, its config entry and its language lines')]
class MakeContentType extends Command
{
    public function handle(ContentTypeGenerator $generator): int
    {
        if ($this->laravel->configurationIsCached()) {
            $this->components->error('The config is cached, so the types of config/hata.php may not be the registered ones. Run `php artisan config:clear` first.');

            return self::FAILURE;
        }

        $block = (bool) $this->option('block');

        try {
            $type = $generator->generate(
                (string) $this->argument('name'),
                $this->option('key') ?: null,
                $this->option('base') ?: null,
                (bool) $this->option('tree'),
                (string) $this->option('icon'),
                $block,
            );
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->components->error('Nothing was changed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(($block ? 'Block' : 'Content')." type [{$type->key}] created.");
        $this->components->twoColumnDetail($this->relative($type->classFile), 'created');

        foreach ($type->created as $file) {
            $this->components->twoColumnDetail($this->relative($file), basename($file) === 'hata.php' ? 'published' : 'created');
        }

        foreach (array_diff($type->updated, $type->created) as $file) {
            $this->components->twoColumnDetail($this->relative($file), 'updated');
        }

        foreach ($type->manual as $manual) {
            $this->components->warn("Could not update {$this->relative($manual['file'])}. Add these lines by hand:");
            $this->line($manual['lines']);
        }

        $this->components->bulletList(array_filter([
            'Translate the new lines in lang/*/hata_content.php and lang/*/hata_permissions.php (they are in English).',
            "Run `php artisan hata:permissions-sync`, then give the {$type->key}.* permissions to roles (Admin → Roles).",
            'If the config or the routes are cached, rebuild them (`php artisan optimize`).',
            $block ? null : 'If the type has a base path, run `php artisan hata:content-check`: a page already at that address would be hidden by it.',
        ]));

        return self::SUCCESS;
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
