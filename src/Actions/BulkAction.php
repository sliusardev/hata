<?php

namespace Hata\Actions;

/**
 * An action on the selected records of a table (Filament's `BulkAction`), drawn in its selection bar: its closures get
 * `$records`, the selection read again through the table's own query (so a key outside it is never handed over). By
 * default the selection is cleared after it runs (`deselectRecordsAfterCompletion(false)` keeps it), the records are
 * read in one query (`fetchSelectedRecords(false)` hands over the keys alone, as `$records` of unsaved models holding
 * only their key; `chunkSelectedRecords()` sets the query's chunk for an action that walks them with `each()`).
 */
class BulkAction extends Action
{
    protected bool $deselectsRecordsAfterCompletion = true;

    protected bool $fetchesSelectedRecords = true;

    protected ?int $selectedRecordsChunk = null;

    public function deselectRecordsAfterCompletion(bool $condition = true): static
    {
        $this->deselectsRecordsAfterCompletion = $condition;

        return $this;
    }

    /**
     * `fetchSelectedRecords(false)`: `$records` holds models with their key alone, no query (an action that works on
     * the keys: a mass update through the table's query).
     */
    public function fetchSelectedRecords(bool $condition = true): static
    {
        $this->fetchesSelectedRecords = $condition;

        return $this;
    }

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
}
