<?php

namespace Hata\Rules;

use Hata\Resources\Resource;
use Hata\Support\Resources\ResourcePaths;
use Illuminate\Database\Eloquent\Model;

/**
 * A slug typed in a public resource's Address card (`PublicSlug`'s checks): not reserved at the first level below
 * the base (at the root also no public base and no path another root source holds: `ResourcePaths::isReserved()`), and the path it gives the record under its parent (the one loaded on the record: `SaveRecord` validates
 * after `ResourcePaths::lockForSave()` kept the locked row there) not held in the record's language by another record
 * of any resource that shares the base, trashed ones included. Messages `hata::resources.form.slug.*`.
 */
class ResourceSlug extends PublicSlug
{
    private ?string $parentPath = null;

    private bool $parentRead = false;

    public function __construct(
        private readonly Resource $resource,
        private readonly Model $record,
    ) {}

    protected function messages(): string
    {
        return 'hata::resources.form.slug';
    }

    protected function isReserved(string $slug): bool
    {
        $paths = app(ResourcePaths::class);

        return $paths->isReserved($this->resource, $paths->localeOf($this->resource, $this->record), $this->parentPath(), $slug);
    }

    protected function pathFor(string $slug): string
    {
        $parentPath = $this->parentPath();

        return $parentPath === null ? $slug : $parentPath.'/'.$slug;
    }

    protected function holder(string $path): ?Model
    {
        $paths = app(ResourcePaths::class);

        return $paths->holder($this->resource, $path, $paths->localeOf($this->resource, $this->record), $this->record);
    }

    private function parentPath(): ?string
    {
        if (! $this->parentRead) {
            $this->parentPath = app(ResourcePaths::class)->parentPath($this->resource, $this->record);
            $this->parentRead = true;
        }

        return $this->parentPath;
    }
}
