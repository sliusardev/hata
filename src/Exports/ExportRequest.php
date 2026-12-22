<?php

namespace Hata\Exports;

use Hata\Tables\ListState;

/**
 * An export as the dialog asked for it: enough to build the same list again in another request or in a job. Kept on the
 * server (the cache, the queue), never sent to the browser.
 */
final readonly class ExportRequest
{
    /**
     * @param  list<string>  $columns  names of the exporter's columns, in any order
     * @param  list<int|string>|null  $keys  the ticked records; null for the whole list
     */
    public function __construct(
        public string $panel,
        public string $resource,
        public int|string $userId,
        public string $locale,
        public ExportFormat $format,
        public array $columns,
        public ListState $state,
        public ?array $keys = null,
    ) {}

    /**
     * Plain values only, so any cache store and `serializable_classes` take it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [...get_object_vars($this), 'format' => $this->format->value, 'state' => get_object_vars($this->state)];
    }

    /**
     * @param  array<string, mixed>  $data  `toArray()`'s
     */
    public static function fromArray(array $data): self
    {
        return new self(...[...$data, 'format' => ExportFormat::from($data['format']), 'state' => new ListState(...$data['state'])]);
    }
}
