<?php

namespace Hata\Support\Resources;

/**
 * What ResourceGenerator did: the class it wrote, the files it made and changed, the lines it could not place, and
 * the columns of the model's table it left out of the form and the list.
 */
final readonly class GeneratedResource
{
    /**
     * @param  class-string  $class
     * @param  string  $model  The model's class (with `--migration`, the one just written).
     * @param  list<string>  $created  Files made besides the class: the model and its migration, the published config, missing language files.
     * @param  list<string>  $updated  Files that received their lines.
     * @param  list<array{file: string, lines: string}>  $manual  Lines to add by hand, with the file they belong to.
     * @param  array<string, string>  $skipped  Columns of the table left out, each with the reason.
     */
    public function __construct(
        public string $key,
        public string $class,
        public string $classFile,
        public string $model,
        public array $created,
        public array $updated,
        public array $manual,
        public array $skipped,
    ) {}
}
