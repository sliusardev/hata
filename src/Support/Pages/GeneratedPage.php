<?php

namespace Hata\Support\Pages;

use Hata\Pages\Page;

/**
 * What PageGenerator did: the class it wrote, the files it made and changed, and the lines it could not place.
 */
final readonly class GeneratedPage
{
    /**
     * @param  class-string<Page>  $class
     * @param  list<string>  $created  Files made besides the class: the published config, missing language files.
     * @param  list<string>  $updated  Files that received their lines.
     * @param  list<array{file: string, lines: string}>  $manual  Lines to add by hand, with the file they belong to.
     * @param  string  $path  The page's address under the admin: its key, or `<cluster key>/<key>` in a cluster.
     */
    public function __construct(
        public string $key,
        public string $class,
        public string $classFile,
        public array $created,
        public array $updated,
        public array $manual,
        public string $path,
    ) {}
}
