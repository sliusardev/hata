<?php

namespace Hata\Outbox;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * The email layouts of a message: the package's views, and the files of the site in `resources/views/hata/mail/<message>/`,
 * one of which replaces the package's of the same name. The theme has no part in them.
 */
final class Layouts
{
    private const string NAME = '/^[a-z0-9]+(-[a-z0-9]+)*\z/';

    private const string EXTENSION = '.blade.php';

    /**
     * @return array<string, string> name => label
     */
    public function options(OutgoingMessage $message): array
    {
        $names = array_keys($message->layouts());

        foreach (glob($this->folder($message::key()).'/*'.self::EXTENSION) ?: [] as $file) {
            $name = basename($file, self::EXTENSION);

            if ($this->isName($name)) {
                $names[] = $name;
            }
        }

        $labels = $message->layoutLabels();
        $options = [];

        foreach (array_unique($names) as $name) {
            $line = 'hata_mail.'.$message::key().'.'.$name;
            $options[$name] = Lang::has($line) ? (string) __($line) : ($labels[$name] ?? Str::headline($name));
        }

        return $options;
    }

    /**
     * What draws the layout: the site's file (a path) or the package's view; the package's first when there is no name.
     * Null when there is no layout of this name.
     */
    public function view(OutgoingMessage $message, ?string $name): ?string
    {
        $name ??= array_key_first($message->layouts());

        return $this->siteFile($message, $name) ?? $message->layouts()[$name] ?? null;
    }

    /**
     * The plain text of a layout: the site's `<name>-text`, else the package's for the name, else for its first.
     * Null when the package has none.
     */
    public function textView(OutgoingMessage $message, ?string $name): ?string
    {
        $layouts = $message->layouts();
        $name ??= array_key_first($layouts);
        $site = $this->isName($name) ? $this->folder($message::key())."/{$name}-text".self::EXTENSION : null;

        if ($site !== null && is_file($site)) {
            return $site;
        }

        $view = ($layouts[$name] ?? $layouts[array_key_first($layouts)]).'-text';

        return view()->exists($view) ? $view : null;
    }

    public function folder(string $key): string
    {
        return rtrim((string) (config('hata.outbox.layouts_path') ?? resource_path('views/hata/mail')), '/').'/'.str_replace('.', '-', $key);
    }

    private function siteFile(OutgoingMessage $message, string $name): ?string
    {
        $file = $this->folder($message::key()).'/'.$name.self::EXTENSION;

        return $this->isName($name) && is_file($file) ? $file : null;
    }

    /**
     * Whether a layout may be called so.
     */
    public function isName(string $name): bool
    {
        return preg_match(self::NAME, $name) === 1 && ! str_ends_with($name, '-text');
    }
}
