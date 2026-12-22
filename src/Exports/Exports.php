<?php

namespace Hata\Exports;

use Generator;
use Hata\Contracts\HataUser;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panels;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Resources\ResourceListQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Exports of lists: keeps what was asked for (`url()`), and gives the rows of it to the address and to the job. Every way
 * goes through `authorize()` and the list's own query, so nobody exports what the list would not show them.
 *
 * Cost: one query for the keys, then chunks of `CHUNK` records with one query per relation each; only the keys are in
 * memory all at once.
 */
final class Exports
{
    public const int CHUNK = 500;

    /**
     * Where the queued exports' files are, on the disk `hata.exports.disk`.
     */
    public const string FOLDER = 'hata-exports';

    /**
     * Where a file is built, under `storage_path()`: emptied by its export, or by `hata:exports-prune` after a crash.
     */
    public const string WORK_FOLDER = 'framework/hata-exports';

    private const int MINUTES = 5;

    public function __construct(
        private readonly Resources $resources,
        private readonly Panels $panels,
        private readonly CurrentPanel $currentPanel,
    ) {}

    /**
     * The address that streams the export, for its user, for a few minutes.
     */
    public function url(ExportRequest $request): string
    {
        $token = Str::random(40);
        $until = now()->addMinutes(self::MINUTES);
        Cache::put($this->cacheKey($token), $request->toArray(), $until);

        return URL::temporarySignedRoute('exports.show', $until, ['token' => $token]);
    }

    public function find(string $token): ?ExportRequest
    {
        $data = Cache::get($this->cacheKey($token));

        return is_array($data) ? ExportRequest::fromArray($data) : null;
    }

    /**
     * `authorizeList()` for a request.
     *
     * @throws AuthorizationException
     */
    public function authorize(ExportRequest $request, HataUser $user): Resource
    {
        return $this->authorizeList($request->panel, $request->resource, $request->userId, $user);
    }

    /**
     * Checks everything the list checks, again: the panel, the resource in it, the list's permission and `export`.
     * Puts the request in the panel, as a page of it does. The user must be signed in (`Auth`): the site's queries ask it.
     *
     * @throws AuthorizationException
     */
    public function authorizeList(string $panelId, string $key, int|string $ownerId, HataUser $user): Resource
    {
        $panel = $this->panels->find($panelId);
        $resource = $this->resources->find($key);

        if ((string) $user->getAuthIdentifier() !== (string) $ownerId
            || $panel === null
            || ! Gate::forUser($user)->allows('hata.panel', $panel)
            || $resource === null
            || $resource->getExporter() === null
            || ! in_array($panelId, $this->resources->panelsOf($resource), true)
            || ! $resource->isAvailable()
            || ! array_any(['view', 'edit', 'create'], fn (string $action): bool => $resource->allows($action, $user))
            || ! $resource->allows('export', $user)) {
            throw new AuthorizationException;
        }

        $this->currentPanel->set($panel);

        return $resource;
    }

    /**
     * Writes the export to a path and logs who takes what (never the data): at the start, since a download broken off has
     * given its rows away too, and the number of rows at the end.
     */
    public function write(ExportRequest $request, Resource $resource, string $path, ?string $workFolder = null): int
    {
        $context = ['user' => $request->userId, 'list' => $resource->target(), 'format' => $request->format->value];
        Log::info('Hata: the export of a list started.', $context);

        $written = ExportFile::write($request->format, $this->rows($request, $resource), $path, $workFolder);
        Log::info('Hata: a list was exported.', [...$context, 'rows' => $written]);

        return $written;
    }

    /**
     * The export in a file of its own under `WORK_FOLDER`; the caller deletes it. Nothing is left when it fails.
     *
     * @return array{string, int} its path and the number of rows
     */
    public function writeFile(ExportRequest $request, Resource $resource): array
    {
        $folder = storage_path(self::WORK_FOLDER.'/'.Str::random(40));
        $path = $folder.'.'.$request->format->extension();
        File::ensureDirectoryExists($folder, 0700);

        try {
            return [$path, $this->write($request, $resource, $path, $folder)];
        } catch (Throwable $exception) {
            File::delete($path);

            throw $exception;
        } finally {
            File::deleteDirectory($folder);
        }
    }

    /**
     * The headings, then a row per record. The list is fixed by its keys at the start: a record added, or taken out of
     * the tab by someone meanwhile (a message read), neither repeats nor drops a row. One deleted for good is left out.
     *
     * @return Generator<int, list<mixed>>
     */
    public function rows(ExportRequest $request, Resource $resource): Generator
    {
        /** @var class-string<Exporter> $exporter */
        $exporter = $resource->getExporter();
        $query = $exporter::modifyQuery($this->query($request, $resource));
        $columns = [];

        foreach ($exporter::getColumns() as $column) {
            if (in_array($column->name, $request->columns, true)) {
                $columns = [...$columns, ...$column->expand($query->clone())];
            }
        }

        $model = $query->getModel();
        $query->with(array_values(array_unique(array_filter(array_map(fn (ExportColumn $column): ?string => $column->relation($model), $columns)))));

        [$keys, $records] = [$this->keys($query), $this->withoutConditions($query)];

        yield array_map(fn (ExportColumn $column): string => $column->heading($resource), $columns);

        for ($offset = 0, $count = count($keys); $offset < $count; $offset += self::CHUNK) {
            $chunk = array_slice($keys, $offset, self::CHUNK);
            $found = $records->clone()->whereKey($chunk)->get()->getDictionary();

            foreach ($chunk as $key) {
                if (($record = $found[$key] ?? null) !== null) {
                    yield array_map(fn (ExportColumn $column): mixed => $column->valueFor($record), $columns);
                }
            }
        }
    }

    /**
     * The list's rows, in its order.
     *
     * @return Builder<Model>
     */
    private function query(ExportRequest $request, Resource $resource): Builder
    {
        /** @var Builder<Model> $query */
        $query = new ResourceListQuery($resource, $request->state)->rows();

        return $request->keys !== null ? $query->whereKey($request->keys) : $query;
    }

    /**
     * Every row's key in the list's order. What the query selects besides the table's columns stays: the order may be by it.
     *
     * @param  Builder<Model>  $query
     * @return list<int|string>
     */
    private function keys(Builder $query): array
    {
        $model = $query->getModel();
        $base = $query->clone()->toBase();
        $key = $model->getQualifiedKeyName();

        if ($base->distinct === false) {
            $base->columns = array_map(fn (mixed $column): mixed => in_array($column, ['*', $model->getTable().'.*'], true) ? $key : $column, $base->columns ?? [$key]);
        }

        $keys = [];

        foreach ($base->cursor() as $row) {
            $keys[] = $row->{$model->getKeyName()};
        }

        return $keys;
    }

    /**
     * The query with its columns, joins and relations and none of its conditions, to read the records the keys name.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function withoutConditions(Builder $query): Builder
    {
        // the scopes first add what they select, then are not asked again
        $records = $query->clone()->applyScopes()->withoutGlobalScopes()->reorder();
        $base = $records->getQuery();
        $base->wheres = [];
        $base->havings = null;
        $base->setBindings([], 'where')->setBindings([], 'having');

        return $records;
    }

    private function cacheKey(string $token): string
    {
        return 'hata.exports.'.$token;
    }
}
