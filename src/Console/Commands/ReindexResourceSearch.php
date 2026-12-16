<?php

namespace Hata\Console\Commands;

use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A resource's record has its search index written when it is saved, so a field or column made searchable later is
 * found only in records saved since. This rebuilds the index of every stored row of one resource or of all of them,
 * through the model (neither the resource's `getEloquentQuery()` nor the model's global scopes narrow it), and leaves their dates
 * and events alone. Safe to run again: only rows whose index changed are written. A resource whose model is not
 * `Searchable` has no index and is skipped.
 */
#[Signature('hata:resources-reindex-search {resource? : The key of one resource; every resource when left out}')]
#[Description('Rebuild the search index of the resources\' records, after a field or column was made searchable')]
class ReindexResourceSearch extends Command
{
    public function handle(Resources $resources): int
    {
        $key = $this->argument('resource');
        // a content type's records fill their own index (`hata:content-reindex-search`); a group owns no records
        $all = array_filter($resources->all(), fn (Resource $resource): bool => $resource->kind() !== ResourceKind::Content && ! $resource->isGroup());

        if (is_string($key)) {
            if (! isset($all[$key])) {
                $this->components->error("Unknown resource [{$key}].");

                return self::FAILURE;
            }

            $all = [$key => $all[$key]];
        }

        $searchable = $resources->searchable();

        foreach ($all as $key => $resource) {
            if (! isset($searchable[$key])) {
                $this->components->warn("Skipped [{$key}]: its model is not searchable.");

                continue;
            }

            [$updated, $checked] = $this->reindex($resource);

            $this->components->info("Updated the search index of {$updated} of {$checked} records of [{$key}].");
        }

        return self::SUCCESS;
    }

    /**
     * Writes the index of each row whose index changed, 500 rows at a time.
     *
     * @return array{int, int} the rows updated and the rows checked
     */
    private function reindex(Resource $resource): array
    {
        $form = ResourceForm::for($resource);
        $model = $resource->newModel();
        $checked = 0;
        $updated = 0;

        $model->newQueryWithoutScopes()->chunkById(500, function (Collection $records) use ($form, $model, &$checked, &$updated): void {
            foreach ($records as $record) {
                /** @var Model $record */
                $checked++;

                assert(method_exists($record, 'fillSearchIndex'));   // only a Searchable model's rows reach here
                $record->fillSearchIndex($form->searchTexts($record));

                if (! $record->isDirty('search_index')) {
                    continue;
                }

                $model->newQueryWithoutScopes()->whereKey($record->getKey())->toBase()->update(['search_index' => $record->getAttribute('search_index')]);
                $updated++;
            }
        });

        return [$updated, $checked];
    }
}
