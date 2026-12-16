<?php

namespace Hata\Console\Commands;

use Hata\Content\BlocksResource;
use Hata\Hata;
use Hata\Pages\Pages;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('hata:cluster
    {name : The name of the cluster, such as Reports or Finance}')]
#[Description('Create a cluster of admin pages (one menu entry, its pages as tabs): its class in app/Hata/Clusters')]
class MakeCluster extends Command
{
    public function handle(Pages $pages): int
    {
        $name = Str::studly(preg_replace('/Cluster\z/', '', trim((string) $this->argument('name'))) ?? '');

        if (preg_match('/\A[A-Z][A-Za-z0-9]*\z/', $name) !== 1) {
            $this->components->error("The name [{$this->argument('name')}] cannot be a class name. Use the cluster's name, such as Reports.");

            return self::FAILURE;
        }

        $class = $name.'Cluster';
        $key = Str::kebab($name);
        $classFile = app_path("Hata/Clusters/{$class}.php");

        $problem = match (true) {
            file_exists($classFile) => "The file [{$this->relative($classFile)}] already exists.",
            BlocksResource::keyRefusal($key, 'cluster') !== null => BlocksResource::keyRefusal($key, 'cluster').' Choose another name.',
            in_array($key, Pages::ROUTE_NAME_SEGMENTS, true) => "The key [{$key}] names the routes of the admin's pages and clusters (`admin.{$key}.…`). Choose another name.",
            $pages->has($key) => "The key [{$key}] is already the page {$pages->find($key)?->class}. Choose another name.",
            isset($pages->clusters()[$key]) => "The key [{$key}] is already the cluster ".$pages->clusters()[$key]::class.'. Choose another name.',
            in_array($key, Pages::takenSegments(), true) => "The key [{$key}] is the first segment of the admin's own pages. Choose another name.",
            default => null,
        };

        if ($problem !== null) {
            $this->components->error($problem.' Nothing was changed.');

            return self::FAILURE;
        }

        if (! is_dir(dirname($classFile))) {
            mkdir(dirname($classFile), 0755, true);
        }

        file_put_contents($classFile, strtr((string) file_get_contents(Hata::path('stubs/cluster.stub')), [
            '{{ class }}' => $class,
            '{{ name }}' => $name,
            '{{ key }}' => $key,
            '{{ title }}' => Str::ucfirst(Str::lower(Str::snake($name, ' '))),
        ]));

        $this->components->info("Cluster [{$key}] created at /".config('hata.panel.path')."/{$key}.");
        $this->components->twoColumnDetail($this->relative($classFile), 'created');
        $this->components->bulletList([
            "Add pages to it with `php artisan hata:page <Name> --cluster={$name}`, or return {$class}::class from an existing page's cluster().",
            'The cluster shows in the menu once it has a page the user may open.',
        ]);

        return self::SUCCESS;
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
