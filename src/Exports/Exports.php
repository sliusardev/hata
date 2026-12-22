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
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Exports of lists: keeps what was asked for (`url()`), and gives the rows of it to the address and to the job. Every way
 * goes through `authorize()` and the list's own query, so nobody exports what the list would not show them.
 *
 * Cost: chunks of `CHUNK` records with one query per relation each; one record in the file at a time.
 */
final class Exports
{
    public const int CHUNK = 500;

    /**
     * Where the queued exports' files are, on the disk `hata.exports.disk`.
     */
    public const string FOLDER = 'hata-exports';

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
     * Checks everything the list checks, again: the panel, the resource in it, the list's permission and `export`.
     * Puts the request in the panel, as a page of it does. The user must be signed in (`Auth`): the site's queries ask it.
     *
     * @throws AuthorizationException
     */
    public function authorize(ExportRequest $request, HataUser $user): Resource
    {
        $panel = $this->panels->find($request->panel);
        $resource = $this->resources->find($request->resource);

        if ((string) $user->getAuthIdentifier() !== (string) $request->userId
            || $panel === null
            || ! Gate::forUser($user)->allows('hata.panel', $panel)
            || $resource === null
            || $resource->getExporter() === null
            || ! in_array($request->panel, $this->resources->panelsOf($resource), true)
            || ! $resource->isAvailable()
            || ! array_any(['view', 'edit', 'create'], fn (string $action): bool => $resource->allows($action, $user))
            || ! $resource->allows('export', $user)) {
            throw new AuthorizationException;
        }

        $this->currentPanel->set($panel);

        return $resource;
    }

    /**
     * Writes the export to a path and logs who took what (never the data).
     */
    public function write(ExportRequest $request, Resource $resource, string $path): int
    {
        $written = ExportFile::write($request->format, $this->rows($request, $resource), $path);

        Log::info('Hata: a list was exported.', ['user' => $request->userId, 'list' => $resource->target(), 'rows' => $written, 'format' => $request->format->value]);

        return $written;
    }

    /**
     * The headings, then a row per record.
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

        yield array_map(fn (ExportColumn $column): string => $column->heading($resource), $columns);

        foreach ($query->lazy(self::CHUNK) as $record) {
            yield array_map(fn (ExportColumn $column): mixed => $column->valueFor($record), $columns);
        }
    }

    /**
     * The list's rows, in its order. A record added while the file is written stays out: it would push the others along,
     * and a chunk would repeat one.
     *
     * @return Builder<Model>
     */
    private function query(ExportRequest $request, Resource $resource): Builder
    {
        /** @var Builder<Model> $query */
        $query = new ResourceListQuery($resource, $request->state)->rows();
        $model = $query->getModel();

        if ($request->keys !== null) {
            return $query->whereKey($request->keys);
        }

        if ($model->getIncrementing() && ($last = $model->newQueryWithoutScopes()->max($model->getKeyName())) !== null) {
            $query->where($model->getQualifiedKeyName(), '<=', $last);
        }

        return $query;
    }

    private function cacheKey(string $token): string
    {
        return 'hata.exports.'.$token;
    }
}
