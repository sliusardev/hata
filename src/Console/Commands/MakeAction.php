<?php

namespace Hata\Console\Commands;

use Hata\Hata;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('hata:action
    {name : The name of the action, such as ChangeStatus}
    {--bulk : An action on the selected records of a list (a BulkAction)}')]
#[Description('Create an action class (a record or header action, or with --bulk an action on selected records): its class in app/Hata/Actions')]
class MakeAction extends Command
{
    public function handle(): int
    {
        $bulk = (bool) $this->option('bulk');
        $name = preg_replace('/(Bulk)?Action\z/', '', Str::studly(trim((string) $this->argument('name')))) ?? '';

        if (preg_match('/\A[A-Z][A-Za-z0-9]*\z/', $name) !== 1) {
            $this->components->error("The name [{$this->argument('name')}] cannot be a class name. Use the action's name, such as ChangeStatus.");

            return self::FAILURE;
        }

        $class = $name.($bulk ? 'BulkAction' : 'Action');
        $key = Str::camel($name);
        $classFile = app_path("Hata/Actions/{$class}.php");

        if (file_exists($classFile)) {
            $this->components->error("The file [{$this->relative($classFile)}] already exists. Nothing was changed.");

            return self::FAILURE;
        }

        if (! is_dir(dirname($classFile))) {
            mkdir(dirname($classFile), 0755, true);
        }

        file_put_contents($classFile, strtr((string) file_get_contents(Hata::path($bulk ? 'stubs/action-bulk.stub' : 'stubs/action.stub')), [
            '{{ class }}' => $class,
            '{{ key }}' => $key,
        ]));

        $this->components->info("Action [{$key}] created.");
        $this->components->twoColumnDetail($this->relative($classFile), 'created');
        $this->components->bulletList($bulk ? [
            "List it in a resource's bulkActions(): `{$class}::make()`.",
            "Its label is the line `hata_resources.<resource key>.actions.{$key}` when there is one, or set it with ->label().",
        ] : [
            "List it in a resource's recordActions() or getHeaderActions(): `{$class}::make()`.",
            "Its label is the line `hata_resources.<resource key>.actions.{$key}` when there is one, or set it with ->label().",
        ]);

        return self::SUCCESS;
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
