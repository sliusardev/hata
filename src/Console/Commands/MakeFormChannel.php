<?php

namespace Hata\Console\Commands;

use Hata\Hata;
use Hata\Inbox\Channels\Channels;
use Hata\Support\Install\ConfigFileEdits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

#[Signature('hata:form-channel
    {name : The name of the channel, such as Discord or Viber}')]
#[Description('Create a way for the public forms\' messages to go on: its class in app/Hata/FormChannels and its config entry')]
class MakeFormChannel extends Command
{
    public function handle(Channels $channels, ConfigFileEdits $files): int
    {
        $name = Str::studly(preg_replace('/Channel\z/', '', trim((string) $this->argument('name'))) ?? '');
        $class = $name.'Channel';
        $type = Str::kebab($name);
        $classFile = app_path("Hata/FormChannels/{$class}.php");
        $configFile = config_path('hata.php');

        $problem = match (true) {
            $this->laravel->configurationIsCached() => 'The config is cached, so the channels of config/hata.php may not be the registered ones. Run `php artisan config:clear` first.',
            preg_match('/\A[A-Z][A-Za-z0-9]*\z/', $name) !== 1 => "The name [{$this->argument('name')}] cannot be a class name. Use the channel's name, such as Discord.",
            strlen($type) > 64 => 'The name is too long: 64 characters at most.',
            in_array($type, $channels->types(), true) => "There is a channel [{$type}] already. Choose another name.",
            File::exists($classFile) => "The file [{$this->relative($classFile)}] already exists.",
            default => null,
        };

        if ($problem !== null) {
            $this->components->error($problem.' Nothing was changed.');

            return self::FAILURE;
        }

        $line = "            {$class}::class,\n";
        $edit = [
            'file' => $configFile,
            'lines' => "use App\\Hata\\FormChannels\\{$class};\n\n'forms' => [\n    'channels' => [\n        {$class}::class,\n    ],\n],\n",
            'inserts' => [['section' => 'channels', 'parent' => 'forms', 'lines' => $line]],
            'import' => "App\\Hata\\FormChannels\\{$class}",
            'expect' => 'forms.channels',
            'contains' => "App\\Hata\\FormChannels\\{$class}",
        ];
        $created = [];
        $originals = [];

        try {
            $files->ensureFiles([$edit], $configFile, [], $created);
            File::ensureDirectoryExists(dirname($classFile));
            File::put($classFile, strtr(File::get(Hata::path('stubs/form-channel.stub')), [
                '{{ class }}' => $class,
                '{{ type }}' => $type,
                '{{ label }}' => Str::headline($name),
            ]));
            $listed = $files->apply($edit, $originals);
        } catch (Throwable $exception) {
            foreach ($originals as $file => $original) {
                File::put($file, $original);
            }

            File::delete([$classFile, ...$created]);
            $this->components->error('Nothing was changed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Form channel [{$type}] created.");
        $this->components->twoColumnDetail($this->relative($classFile), 'created');

        if ($listed) {
            $this->components->twoColumnDetail($this->relative($configFile), $created === [] ? 'updated' : 'published');
        } else {
            $this->components->warn("Could not update {$this->relative($configFile)}. Add these lines by hand:");
            $this->line($edit['lines']);
        }

        $this->components->bulletList([
            'Write its fields in schema() and the sending in send().',
            'It is in "Add channel" at /'.config('hata.panel.path').'/form-channels; "Send a test" there tries it.',
            'Where the config is cached (a production server), rebuild the cache when you deploy (`php artisan optimize`).',
        ]);

        return self::SUCCESS;
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
