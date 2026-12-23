<?php

namespace Hata\Themes;

use Hata\Content\ContentType;
use Hata\Content\Types\HomeType;
use Hata\Models\Entry;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Support\Seo\PageMeta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\FileViewFinder;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Which view draws a public page: the first that exists of a chain that starts in the theme in use and always ends at
 * Hata's built-in view, or a resource's own (`Resource::publicView()`), never at another theme. Scoped: each answer is remembered for the request. Without a theme
 * every chain is its last step and no theme is decided or put in use beyond `Themes::inUse()`, which runs no query.
 */
final class ThemeViews
{
    /**
     * The folder a published home's templates sit in, and the one inside it for the home that is not public.
     */
    public const string HOME_FOLDER = 'home';

    public const string UNPUBLISHED_FOLDER = 'unpublished';

    /**
     * The views coverage() reports on: the kind of page => the theme's view for it.
     */
    private const array COVERAGE = [
        'entry' => 'entry',
        'list' => 'list',
        'term' => 'term',
        'home' => 'home',
    ];

    /**
     * @var array<string, string> chain => the view chosen
     */
    private array $chosen = [];

    /**
     * @var array<string, array<string, string>> theme key => the home templates its `home/` folder holds
     */
    private array $homeTemplates = [];

    public function __construct(
        private readonly Themes $themes,
        private readonly ThemeRepository $repository,
    ) {}

    /**
     * A record: the template its type chooses in code, then the editor's (`theme::templates.<key>`, template()) → `theme::types.<type>.entry` → `theme::entry` →
     * `hata::site.entry`.
     */
    public function entry(Entry $entry): string
    {
        return $this->first([...$this->template($entry), "types.{$entry->type}.entry", 'entry'], 'hata::site.entry');
    }

    /**
     * A term: the template its taxonomy chooses in code, then the editor's (`theme::templates.<key>`) → `theme::terms.<taxonomy>` → `theme::term` →
     * `hata::site.term`.
     */
    public function term(Entry $term): string
    {
        return $this->first([...$this->template($term), "terms.{$term->type}", 'term'], 'hata::site.term');
    }

    /**
     * A type's list: `theme::types.<type>.list` → `theme::list` → `hata::site.list`.
     */
    public function list(ContentType $type): string
    {
        return $this->first(["types.{$type->key()}.list", 'list'], 'hata::site.list');
    }

    /**
     * A resource's record: the template its resource names for it in code (`theme::resources.<key>.<template>`, a key
     * other than `show` and `list`, else skipped) → `theme::resources.<key>.show` → the resource's own
     * (`builtInResource()`).
     */
    public function resource(Resource $resource, Model $record): string
    {
        return $this->first([...$this->own($resource, $resource->template($record)), "resources.{$resource->key()}.show"], self::builtInResource($resource, $record));
    }

    /**
     * The end of a record's chain, also what replaces a theme's view that throws: the view the resource brings
     * (`Resource::publicView()`, a package's), else `hata::site.resource`.
     */
    public static function builtInResource(Resource $resource, Model $record): string
    {
        return $resource->publicView($record) ?? 'hata::site.resource';
    }

    /**
     * A resource's list at its bare base: the template its resource names in code
     * (`theme::resources.<key>.<listTemplate>`) → `theme::resources.<key>.list` → the resource's own (`builtInResourceList()`).
     */
    public function resourceList(Resource $resource): string
    {
        return $this->first([...$this->own($resource, $resource->listTemplate()), "resources.{$resource->key()}.list"], self::builtInResourceList($resource));
    }

    /**
     * The end of a list's chain: `Resource::publicListView()`, else `hata::site.resource-list`.
     */
    public static function builtInResourceList(Resource $resource): string
    {
        return $resource->publicListView() ?? 'hata::site.resource-list';
    }

    /**
     * A `Builder`'s block of a kind: `theme::builder.<field>.<type>` (the field's own look of the kind) →
     * `theme::builder.<type>`; null when neither exists or no theme is in use (Hata ships no block views: the kinds
     * are the site's).
     */
    public function builder(string $field, string $type): ?string
    {
        $view = $this->first(["builder.{$field}.{$type}", "builder.{$type}"], '');

        return $view === '' ? null : $view;
    }

    /**
     * The step a template chosen in code adds to a resource's chain: `resources.<key>.<template>`, the chain's own
     * views (`show`, `list`) left out.
     *
     * @return list<string>
     */
    private function own(Resource $resource, ?string $template): array
    {
        return $this->chosenInCode("resources.{$resource->key()}", $template, ['show', 'list']);
    }

    /**
     * The step a template chosen in code (a resource's `template()`, a content type's) adds to a chain:
     * `<folder>.<template>` for a key (`ThemeRepository::isKey()`) other than `$reserved`, else nothing. Nothing else
     * is asked: the code is the developer's own, so no manifest has to offer it; `first()` skips it when the theme
     * in use has no such file. In memory.
     *
     * @param  list<string>  $reserved
     * @return list<string>
     */
    private function chosenInCode(string $folder, ?string $template, array $reserved = []): array
    {
        return $this->repository->isKey($template) && ! in_array($template, $reserved, true) ? ["{$folder}.{$template}"] : [];
    }

    /**
     * The home page: with the language's public home record (`HomeType`) its own template first (`home.<key>`: the one
     * its type chooses in code, then the editor's), then `theme::home`, then the record's chain
     * (`theme::types.home.entry`, `theme::entry`, `hata::site.entry`); without one `theme::home`, then `$fallback`
     * (`hata::site.home` or `hata::site.home-plain`, which the caller decides). `$fallback` is not used with a record.
     * The general `templates/` folder is not the home's.
     */
    public function home(?Entry $record, string $fallback): string
    {
        if ($record === null) {
            return $this->first(['home'], $fallback);
        }

        $own = $record->type()->isTaxonomy() ? $this->term($record) : $this->entry($record);

        return $this->first([...$this->homeTemplate($record), 'home'], $own);
    }

    /**
     * The home of a language whose home record is not public there (while a home record exists in some language):
     * `theme::home.unpublished.<key>` for the key its type chooses in code (`HomeType::unpublishedTemplate()`) →
     * `theme::home.unpublished.default` → `theme::home` → `$fallback` (`hata::site.home-plain`).
     */
    public function unpublishedHome(?string $template, string $fallback): string
    {
        $folder = self::HOME_FOLDER.'.'.self::UNPUBLISHED_FOLDER;

        return $this->first([...$this->chosenInCode($folder, $template, ['default']), "{$folder}.default", 'home'], $fallback);
    }

    /**
     * The templates a published home may be drawn with, key => label: the `<key>.blade.php` files right in the theme's
     * `home/` folder (subfolders, `unpublished` and names that are not keys left out), labelled from the key
     * ("winter-sale" → "Winter sale"), in name order. Reads the folder once per theme and request; never puts the
     * theme in use.
     *
     * @return array<string, string>
     */
    public function homeTemplates(ThemeManifest $theme): array
    {
        if (isset($this->homeTemplates[$theme->key])) {
            return $this->homeTemplates[$theme->key];
        }

        $folder = $theme->path.DIRECTORY_SEPARATOR.self::HOME_FOLDER;
        $templates = [];

        foreach (is_dir($folder) ? (scandir($folder) ?: []) : [] as $file) {
            if (! str_ends_with($file, '.blade.php') || ! is_file($folder.DIRECTORY_SEPARATOR.$file)) {
                continue;
            }

            $key = substr($file, 0, -strlen('.blade.php'));

            if ($this->isHomeTemplate($key)) {
                $templates[$key] = Str::ucfirst(str_replace('-', ' ', $key));
            }
        }

        return $this->homeTemplates[$theme->key] = $templates;
    }

    /**
     * The steps a public home record's own template adds to its chain: `home.<key>` for the key its type chooses in
     * code, then for the editor's. A stored value belongs to no theme: one the theme in use lacks is skipped by
     * `first()`, and a value that is not a key (or is `unpublished`) is never joined into a view name. No query.
     *
     * @return list<string>
     */
    private function homeTemplate(Entry $record): array
    {
        $steps = [];

        foreach ([$record->type()->template($record), $record->template] as $key) {
            if (is_string($key) && $this->isHomeTemplate($key)) {
                $steps[] = self::HOME_FOLDER.'.'.$key;
            }
        }

        return $steps;
    }

    /**
     * Whether a value names a published home's template: a key (`ThemeRepository::isKey()`), not `unpublished`.
     */
    private function isHomeTemplate(mixed $key): bool
    {
        return $this->repository->isKey($key) && $key !== self::UNPUBLISHED_FOLDER;
    }

    /**
     * An error page: `theme::errors.<status>` when the theme in use has it, else null (Laravel's own page). No chain
     * beyond that: a theme without a view for the status, and a site without a theme, keep Laravel's error pages.
     */
    public function error(int $status): ?string
    {
        if ($status < 100 || $status > 599) {
            return null;
        }

        $view = $this->first(["errors.{$status}"], '');

        return $view === '' ? null : $view;
    }

    /**
     * The sign-in pages' frame: `theme::auth` when the theme in use has it, else null (`Support\Auth\AuthPage` draws the
     * layout from the settings). Looked for in the theme's folder first, so a theme without it is not booted on these
     * pages. A preview does not count: the pages are the whole site's.
     */
    public function auth(): ?string
    {
        $theme = $this->themes->current();

        if ($theme === null || ! $this->has($theme, 'auth')) {
            return null;
        }

        return $this->themes->previewed() === null && $this->themes->inUse() !== null ? 'theme::auth' : null;
    }

    /**
     * The page after a message sent through a public form: `theme::forms.thanks` → `hata::site.form-thanks`.
     */
    public function formThanks(): string
    {
        return $this->first(['forms.thanks'], 'hata::site.form-thanks');
    }

    /**
     * The steps a record's own template adds to its chain: first the one its type chooses in code
     * (`ContentType::template()`, `templates.<key>`, needing only a key and the file), then the editor's,
     * `templates.<key>` when the record holds a key that the theme in use offers for its type. A stored value belongs
     * to no theme: one the theme in use lacks (the theme was switched or deleted), offers for another type only, or
     * that is not a key at all is skipped, never an error, and never joined into a view name. No query.
     *
     * @return list<string>
     */
    private function template(Entry $entry): array
    {
        // the home record's templates are its `home/` folder's (homeTemplate())
        if ($entry->type() instanceof HomeType) {
            return [];
        }

        $steps = $this->chosenInCode('templates', $entry->type()->template($entry));
        $key = $entry->template;

        if (! $this->repository->isKey($key)) {
            return $steps;
        }

        $offered = $this->themes->inUse()?->manifest()->templatesFor($entry->type) ?? [];

        // a numeric key ('2024') is an int array key
        return in_array($key, array_map(strval(...), array_keys($offered)), true) ? [...$steps, "templates.{$key}"] : $steps;
    }

    /**
     * Which kinds of page a theme has its own view for (the rest fall back to the built-in views): its `entry`,
     * `list`, `term` and `home` views, `error` for any `errors/<status>` view, and `resource` when it has the
     * `resources/<key>/show` view of every resource with public pages and the `resources/<key>/list` view of every one
     * that holds a base (true on a site with none). Reads only that theme's folder; never puts it in use or loads its
     * code.
     *
     * @return array<string, bool> entry, list, term, home, error, resource => whether the theme has its own
     */
    public function coverage(ThemeManifest $theme): array
    {
        $finder = new FileViewFinder(app('files'), [$theme->path]);
        $coverage = [];

        foreach (self::COVERAGE as $kind => $view) {
            $coverage[$kind] = $this->found($finder, $view);
        }

        $coverage['error'] = $this->hasErrorViews($theme->path.DIRECTORY_SEPARATOR.'errors');
        $coverage['resource'] = $this->coversResources($finder);

        return $coverage;
    }

    /**
     * Whether a theme has its own `home` view: one existence check in its folder, without putting it in use (the
     * sitemap lists the homes for it).
     */
    public function hasHome(ThemeManifest $theme): bool
    {
        return $this->has($theme, 'home');
    }

    private function has(ThemeManifest $theme, string $view): bool
    {
        return $this->found(new FileViewFinder(app('files'), [$theme->path]), $view);
    }

    /**
     * The page drawn with `$view`, the view a chain chose; a theme view that throws while rendering is logged once
     * and the page is drawn with `$fallback`, the built-in view, from the same variables and with the head as it was
     * before the theme view ran. Deliberate HTTP control flow from a theme view (`abort()`, an
     * `HttpResponseException`) is not a failure: it is thrown on as it was. Under a theme preview (ThemePreview) the
     * page, whichever view draws it, is `noindex` and `Cache-Control: no-store`.
     *
     * @param  array<string, mixed>  $data
     */
    public function response(string $view, string $fallback, array $data): Response
    {
        // resolved here, not held: PageMeta is scoped to the request
        $meta = app(PageMeta::class);
        // also when the previewed theme failed to boot: the page is still that user's preview, under the strip
        $previewing = $this->themes->previewed() !== null;

        if ($previewing) {
            // a theme preview is one user's view of the site: never indexed, never cached
            $meta->setNoindex();
        }

        $response = $this->render($view, $fallback, $data, $meta);

        return $previewing ? $response->header('Cache-Control', 'no-store') : $response;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function render(string $view, string $fallback, array $data, PageMeta $meta): Response
    {
        if ($view === $fallback || ! str_starts_with($view, 'theme::')) {
            return response()->view($view, $data);
        }

        $snapshot = clone $meta;

        try {
            // Response::setContent() renders the view at once, so a failure surfaces here
            return response()->view($view, $data);
        } catch (Throwable $e) {
            $deliberate = self::httpControlFlow($e);

            if ($deliberate !== null) {
                throw $deliberate;
            }

            $this->themes->renderFailed($view, $e);
            $meta->restore($snapshot);

            // Hata's introduction is never indexed, also when it stands in for a theme's home that failed
            if ($fallback === 'hata::site.home') {
                $meta->setNoindex(true);
            }

            return response()->view($fallback, $data);
        }
    }

    /**
     * The HTTP exception in an exception's chain (Blade wraps what a view throws in a `ViewException`), or null.
     */
    private static function httpControlFlow(Throwable $e): ?Throwable
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof HttpExceptionInterface || $current instanceof HttpResponseException) {
                return $current;
            }
        }

        return null;
    }

    /**
     * A page of a package's own route: `theme::<view>` → the package's view.
     */
    public function page(string $view, string $fallback): string
    {
        return $this->first([$view], $fallback);
    }

    /**
     * The first of the theme's views that exists, else the built-in view.
     *
     * @param  list<string>  $candidates  view names inside the theme
     */
    private function first(array $candidates, string $builtIn): string
    {
        $chain = implode('|', $candidates).'|'.$builtIn;

        if (isset($this->chosen[$chain])) {
            return $this->chosen[$chain];
        }

        $view = $builtIn;

        if ($this->themes->inUse() !== null) {
            foreach ($candidates as $candidate) {
                if (view()->exists('theme::'.$candidate)) {
                    $view = 'theme::'.$candidate;
                    break;
                }
            }
        }

        return $this->chosen[$chain] = $view;
    }

    /**
     * Whether the address sits at the root in every language it has (`root()`, or an array whose every language is
     * `''`). In memory.
     */
    private static function rootEverywhere(?PublicAddress $address): bool
    {
        if ($address === null) {
            return false;
        }

        $bases = $address->bases();

        if (! is_array($bases)) {
            return $bases === '';
        }

        return $bases !== [] && array_all(array_keys($bases), fn (string $locale): bool => $address->isRootIn($locale));
    }

    private function coversResources(FileViewFinder $finder): bool
    {
        $resources = app(Resources::class);

        foreach ($resources->publicResources() as $resource) {
            // content's types are drawn from content's own views (`content/<type>/…`)
            if ($resource->kind() === ResourceKind::Content) {
                continue;
            }

            // a resource at the root in every language, or without a list, has no list to draw
            $listed = $resources->baseOwner($resource) === $resource && $resource->hasPublicList() && ! self::rootEverywhere($resources->address($resource));
            $views = $listed ? ['show', 'list'] : ['show'];

            foreach ($views as $view) {
                if (! $this->found($finder, "resources.{$resource->key()}.{$view}")) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Whether a theme's `errors/` folder holds a view for a status: `<3 digits>.blade.php` or `.php`. Listed, not
     * globbed, so the theme's path is never read as a pattern.
     */
    private function hasErrorViews(string $folder): bool
    {
        if (! is_dir($folder)) {
            return false;
        }

        foreach (scandir($folder) ?: [] as $file) {
            if (preg_match('/^[1-5][0-9]{2}(\.blade)?\.php$/D', $file) === 1 && is_file($folder.DIRECTORY_SEPARATOR.$file)) {
                return true;
            }
        }

        return false;
    }

    private function found(FileViewFinder $finder, string $view): bool
    {
        try {
            $finder->find($view);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
