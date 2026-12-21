<?php

namespace Hata\Actions;

/**
 * An action on the selected records of a table (Filament's `BulkAction`), drawn in its selection bar: its closures get
 * `$records`, the selection read again through the table's own query (so a key outside it is never handed over). By
 * default the selection is cleared after it runs (`deselectRecordsAfterCompletion(false)` keeps it), the records are
 * read in one query (`fetchSelectedRecords(false)` hands over the keys alone, as `$records` of unsaved models holding
 * only their key); with `chunkSelectedRecords($size)` the action's closure is called once per chunk of that size, its
 * `$records` the chunk (the hooks run once, around all of them), as Filament's. The chunks are cut from the records
 * already read (in memory, never a query per chunk): a selection is one page of the list, at most `MAX_RECORDS` keys
 * (a request with more is refused, a 422, before any query).
 */
class BulkAction extends Action
{
    /**
     * The most keys a selection may hold: more than any list's page ("select all" picks the page's rows).
     */
    public const int MAX_RECORDS = 1000;

    protected bool $deselectsRecordsAfterCompletion = true;

    protected bool $fetchesSelectedRecords = true;

    protected ?int $selectedRecordsChunk = null;

    public function deselectRecordsAfterCompletion(bool $condition = true): static
    {
        $this->deselectsRecordsAfterCompletion = $condition;

        return $this;
    }

    /**
     * `fetchSelectedRecords(false)`: `$records` holds unsaved models with their key alone, the rows themselves never
     * read (one query reads only the keys still in the table's query; an action that works on the keys: a mass update
     * through the table's query).
     */
    public function fetchSelectedRecords(bool $condition = true): static
    {
        $this->fetchesSelectedRecords = $condition;

        return $this;
    }

    /**
     * Calls the action once per chunk of `$size` selected records, each call's `$records` the chunk; the last
     * call's result is the action's. The chunks are cut in memory from the selection read in one query (a page of
     * the list at most), not read chunk by chunk.
     */
    public function chunkSelectedRecords(int $size): static
    {
        $this->selectedRecordsChunk = max(1, $size);

        return $this;
    }

    public function shouldDeselectRecordsAfterCompletion(): bool
    {
        return $this->deselectsRecordsAfterCompletion;
    }

    public function shouldFetchSelectedRecords(): bool
    {
        return $this->fetchesSelectedRecords;
    }

    public function getSelectedRecordsChunkSize(): ?int
    {
        return $this->selectedRecordsChunk;
    }

    /**
     * Runs `before`, the action (once per chunk with `chunkSelectedRecords()`, each given its chunk as `$records`) and
     * `after`; the result is the last call's that returned one.
     *
     * @internal the runner
     */
    public function call(): mixed
    {
        $all = $this->records;

        if ($this->selectedRecordsChunk === null || $all === null || $this->actionCallback === null) {
            return parent::call();
        }

        $this->callHooks('before');
        $result = null;

        try {
            foreach ($all->chunk($this->selectedRecordsChunk) as $chunk) {
                $this->records = $all->make($chunk->values()->all());
                $result = $this->evaluate($this->actionCallback) ?? $result;
            }
        } finally {
            $this->records = $all;
        }

        $this->callHooks('after');

        return $result;
    }
}
