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
     * @param  string  $path  The page's address from the site root, without the leading slash: `<admin>/<key>`,
     *                        `<admin>/<cluster key>/<key>` in a cluster, `<cluster path>/<key>` in a cluster with its own path.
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
