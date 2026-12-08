<?php

namespace Hata\Support\Install;

use Hata\Hata;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Adds lines to a site's config and language files as text, by the shape Pint gives them (a top-level
 * `'section' => [` closed by `],` at the same indent, or one inside a top-level parent section; an empty section
 * written on one line, `'section' => [],`, is opened first; a section of null means the end of the returned array),
 * for the generators `make:content-type`, `hata:resource` and `hata:admin-page`. A file that has another shape is left alone, and so
 * is one that no longer loads with the new lines; the caller then hands the lines to the developer to add by hand.
 *
 * An edit: `file`, the `lines` to print when it cannot be applied, the `inserts`, a class to `import` (or null), and
 * how to tell that it arrived: the key `expect` exists in the loaded array and, when `contains` is set, the list under
 * it holds that value.
 *
 * @phpstan-type Edit array{file: string, lines: string, inserts: list<array{section: string|null, lines: string, parent?: string}>, import: string|null, expect: string, contains: string|null}
 */
final class ConfigFileEdits
{
    /**
     * Writes one edit, keeping the file's text in `$originals` first. True also when the file already holds the
     * lines (left from an earlier run or added by hand; it is not touched). False when the file is missing, has
     * another shape, or no longer loads with the lines (it is then put back as it was).
     *
     * @param  Edit  $edit
     * @param  array<string, string>  $originals
     */
    public function apply(array $edit, array &$originals): bool
    {
        if (! File::isFile($edit['file'])) {
            return false;
        }

        if ($this->arrived($edit)) {
            return true;
        }

        $original = File::get($edit['file']);
        $source = $original;

        foreach ($edit['inserts'] as $insert) {
            $source = $insert['section'] === null
                ? $this->insertAtEnd($source, $insert['lines'])
                : $this->insertIntoSection($source, $insert['section'], $insert['lines'], $insert['parent'] ?? null);

            if ($source === null) {
                return false;
            }
        }

        if ($edit['import'] !== null) {
            $source = $this->addImport($source, $edit['import']);

            if ($source === null) {
                return false;
            }
        }

        $originals[$edit['file']] = $original;
        File::put($edit['file'], $source);

        if (! $this->arrived($edit)) {
            File::put($edit['file'], $original);

            return false;
        }

        return true;
    }

    /**
     * Publishes the site's config when it has none (the file the `hata-config` tag copies) and creates the language
     * files the edits need, each with the sections `$sections` names for its file name. Every file made is listed in
     * `$created`, so a failed run can delete it.
     *
     * @param  list<Edit>  $edits
     * @param  array<string, list<string>>  $sections  the empty sections of a new file, by its name (`permissions.php`)
     * @param  list<string>  $created
     */
    public function ensureFiles(array $edits, string $configFile, array $sections, array &$created): void
    {
        if (! File::exists($configFile)) {
            File::ensureDirectoryExists(dirname($configFile));
            File::copy(Hata::path('config/hata.php'), $configFile);
            $created[] = $configFile;
        }

        foreach ($edits as $edit) {
            if (File::exists($edit['file']) || $edit['file'] === $configFile) {
                continue;
            }

            $empty = array_map(fn (string $section): string => "    '{$section}' => [\n    ],\n", $sections[basename($edit['file'])] ?? []);

            File::ensureDirectoryExists(dirname($edit['file']));
            File::put($edit['file'], "<?php\n\nreturn [\n".implode('', $empty)."];\n");
            $created[] = $edit['file'];
        }
    }

    /**
     * One line of a PHP array: `'key' => 'value',`, the value quoted.
     */
    public function pair(string $key, string $value): string
    {
        return "'{$key}' => '".addcslashes($value, "'\\")."',";
    }

    /**
     * Whether the file loads and holds what the edit adds. Reads the file each time it is asked.
     *
     * @phpstan-impure
     *
     * @param  array{file: string, expect: string, contains: string|null}  $edit
     */
    private function arrived(array $edit): bool
    {
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($edit['file'], true);
        }

        try {
            $data = require $edit['file'];
        } catch (Throwable) {
            return false;
        }

        if (! is_array($data) || ! Arr::has($data, $edit['expect'])) {
            return false;
        }

        return $edit['contains'] === null || in_array($edit['contains'], (array) Arr::get($data, $edit['expect']), true);
    }

    /**
     * Adds the lines at the end of an array section (a top-level one, or one inside the top-level `$parent`), or
     * returns null when the file has no such section in the expected shape. A section written empty on one line
     * (`'resources' => [],`) is opened into two lines first.
     */
    private function insertIntoSection(string $source, string $section, string $lines, ?string $parent = null): ?string
    {
        $indent = $parent === null ? '    ' : '        ';
        $body = '/^( {'.strlen($indent).'}\''.preg_quote($section, '/').'\' => \[\n(?:.*\n)*?)( {'.strlen($indent).'}\],\n)/m';
        $empty = '/^( {'.strlen($indent).'}\''.preg_quote($section, '/').'\' => \[)\],\n/m';
        $open = fn (string $text): string => preg_replace($empty, "$1\n{$indent}],\n", $text, 1) ?? $text;

        if ($parent !== null) {
            $outer = '/^    \''.preg_quote($parent, '/').'\' => \[\n(?:.*\n)*?^    \],\n/m';

            if (preg_match($outer, $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
                return null;
            }

            $inner = preg_replace_callback($body, fn (array $found): string => $found[1].$lines.$found[2], $open($match[0][0]), 1, $count);

            return $count === 1 ? substr_replace($source, $inner, $match[0][1], strlen($match[0][0])) : null;
        }

        $result = preg_replace_callback($body, fn (array $found): string => $found[1].$lines.$found[2], $open($source), 1, $count);

        return $count === 1 ? $result : null;
    }

    /**
     * Adds the lines at the end of the returned array (before the file's closing `];`), or returns null when the
     * file does not end with `return [ … ];` in that shape.
     */
    private function insertAtEnd(string $source, string $lines): ?string
    {
        $result = preg_replace_callback('/^(return \[\n(?:.*\n)*?)(\];\n?)\z/m', fn (array $found): string => $found[1].$lines.$found[2], $source, 1, $count);

        return $count === 1 ? $result : null;
    }

    /**
     * Adds a `use` line to the file's block of imports, kept in the order Pint sorts them, or after the opening
     * tag when it has none. Null when another import already has the class's short name (the file would not
     * compile) or the imports are not one block of plain `use` lines.
     */
    private function addImport(string $source, string $fqcn): ?string
    {
        $line = "use {$fqcn};\n";

        if (preg_match_all('/^use [^;\n]+;\n/m', $source, $matches) === 0) {
            return preg_replace('/\A<\?php\n\n?/', "<?php\n\n{$line}\n", $source, 1);
        }

        if (in_array($line, $matches[0], true)) {
            return $source;
        }

        $block = implode('', $matches[0]);
        $short = preg_quote(class_basename($fqcn), '/');

        if (! str_contains($source, $block) || preg_match('/^use [^;\n]*(\\\\| as )'.$short.';$/m', $block) === 1) {
            return null;
        }

        $lines = [...$matches[0], $line];
        usort($lines, fn (string $first, string $second): int => strcasecmp(rtrim($first, ";\n"), rtrim($second, ";\n")));

        return str_replace($block, implode('', $lines), $source);
    }
}
