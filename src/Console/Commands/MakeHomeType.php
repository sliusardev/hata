<?php

namespace Hata\Console\Commands;

use Hata\Support\Content\HomeTypeGenerator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

#[Signature('hata:home')]
#[Description("Create the site's own home page type (app/Hata/HomeType.php) and name it in config/hata.php")]
class MakeHomeType extends Command
{
    public function handle(HomeTypeGenerator $generator): int
    {
        try {
            $type = $generator->generate();
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->components->error('Nothing was changed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Home page type created.');
        $this->components->twoColumnDetail($this->relative($type->classFile), 'created');

        foreach ($type->created as $file) {
            $this->components->twoColumnDetail($this->relative($file), 'published');
        }

        foreach (array_diff($type->updated, $type->created) as $file) {
            $this->components->twoColumnDetail($this->relative($file), 'updated');
        }

        foreach ($type->manual as $manual) {
            $this->components->warn("Could not update {$this->relative($manual['file'])}. Add these lines by hand:");
            $this->line($manual['lines']);
        }

        $this->components->bulletList([
            "Give the home its fields in fields(), and draw them in the theme's home.blade.php.",
            'If the config is cached, rebuild it (`php artisan optimize`).',
        ]);

        return self::SUCCESS;
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
