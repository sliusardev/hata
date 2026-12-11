<?php

namespace Hata\Support\PublicSite;

use Hata\Events\PublicPageResolved;
use Hata\Support\Admin\Registry\ReportsMistakes;
use Hata\Support\Seo\PageMeta;

/**
 * The last step every public page of a record or a list shares before its view renders, whatever its source: the
 * page's own extra variables (a resource's `publicViewData()`) and then the modules' (`Hata::publicViewData()`) are
 * merged over Hata's, the modules' head hooks (`Hata::publicMeta()`) run after the page filled `PageMeta`, and
 * `PublicPageResolved` is dispatched. No hook added on any target: no registry is read.
 *
 * A variable that would replace one of Hata's is a mistake: thrown in the local and testing environments, dropped and
 * logged once per process elsewhere (`ReportsMistakes`), so a production page still renders.
 */
final class PublicPage
{
    use ReportsMistakes;

    public function __construct(
        private readonly PublicViewData $viewData,
        private readonly PublicMetaHooks $metaHooks,
    ) {}

    /**
     * The variables the view gets, for the page of `$record` or `$list` of the source `$sourceKey`, whose hooks are
     * aimed at `$target` (`content.posts`, `resources.equipment`).
     *
     * @param  array<string, mixed>  $data  Hata's variables
     * @param  array<string, mixed>  $extra  the page's own extra variables
     * @return array<string, mixed>
     */
    public function prepare(string $sourceKey, string $target, ?PublicRecord $record, mixed $list, array $data, array $extra = []): array
    {
        $reserved = $data;
        $data = $this->merge($data, $extra, $reserved, "The extra public view data of [{$target}]");

        $this->head($target, $data);

        foreach ($this->viewData->hooksFor($target) as $hook) {
            $data = $this->merge($data, (array) ($hook->callback)($data), $reserved, "The public view data [{$hook->key}] of [{$target}]");
        }

        $this->resolved($sourceKey, $record, $list);

        return $data;
    }

    /**
     * For a page drawn by a site's or a module's own code (a resource's `getPublicPages()`), whose variables are its
     * own: the modules' head hooks, with `$context` (what the page is handed), then the event.
     *
     * @param  array<string, mixed>  $context
     */
    public function replaced(string $sourceKey, string $target, ?PublicRecord $record, mixed $list, array $context): void
    {
        $this->head($target, $context);
        $this->resolved($sourceKey, $record, $list);
    }

    private function resolved(string $sourceKey, ?PublicRecord $record, mixed $list): void
    {
        PublicPageResolved::dispatch($sourceKey, $record, $list);
    }

    /**
     * The modules' head hooks of the target, with the page's variables.
     *
     * @param  array<string, mixed>  $context
     */
    private function head(string $target, array $context): void
    {
        foreach ($this->metaHooks->hooksFor($target) as $hook) {
            ($hook->callback)(app(PageMeta::class), $context);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<array-key, mixed>  $extra
     * @param  array<string, mixed>  $reserved  Hata's variables, whose names cannot be taken
     * @return array<string, mixed>
     */
    private function merge(array $data, array $extra, array $reserved, string $from): array
    {
        foreach ($extra as $name => $value) {
            if (array_key_exists($name, $reserved)) {
                $this->report("{$from} may not replace Hata's variable [{$name}]: give it another name.");

                continue;
            }

            $data[(string) $name] = $value;
        }

        return $data;
    }
}
