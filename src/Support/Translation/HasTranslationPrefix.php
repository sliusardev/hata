<?php

namespace Hata\Support\Translation;

/**
 * Where a definition (a resource, a page, a content type) reads its lines: the site's own `hata_<file>.php`, or a
 * package's files when it names its namespace. Only a key is built here, read by whoever prints the label, so a
 * definition made before the request's language is known is still labelled in it. A site changes a single line of a
 * package as Laravel has it: `lang/vendor/<namespace>/<locale>/<file>.php`.
 */
trait HasTranslationPrefix
{
    /**
     * Where the lines live: empty for the site's lang files (`hata_resources.php`, `hata_pages.php`, `hata_content.php`,
     * `hata_permissions.php`), a package's translation namespace with its colons (`hata-shop::`) for a package.
     */
    public function translationPrefix(): string
    {
        return '';
    }

    /**
     * The translation group of one of the files (`resources`, `pages`, `content`, `permissions`): the site's
     * `hata_<file>` when the prefix is empty, else the package's file (`hata-shop::resources`).
     */
    public function translationGroup(string $file): string
    {
        $prefix = $this->translationPrefix();

        return $prefix === '' ? "hata_{$file}" : $prefix.$file;
    }
}
