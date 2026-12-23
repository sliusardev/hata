<?php

namespace Hata\Resources\Concerns;

use Hata\Contracts\HataUser;
use Hata\Contracts\UsesMedia;
use Hata\Forms\StoredValue;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Model;

/**
 * `UsesMedia` for a resource's model with media fields (`MediaFile`, `Gallery`, `RichEditor`): the media library names
 * the record by its resource and title, links to its edit page, and a deleted file is taken out of the field. The
 * model declares `implements UsesMedia` and uses this trait; `SaveRecord` records the usages.
 *
 * @phpstan-require-extends Model
 *
 * @phpstan-require-implements UsesMedia
 */
trait UsesMediaAsResource
{
    /**
     * "Machine: Press": the resource's label and the record's title.
     */
    public function mediaUsageLabel(string $field): string
    {
        $resource = $this->mediaResource();

        if ($resource === null) {
            return class_basename(static::class).' #'.$this->getKey();
        }

        return (string) __('hata::resources.usage.record', ['type' => $resource->modelLabel(), 'title' => $resource->getRecordTitle($this)]);
    }

    /**
     * The record's edit page, for a viewer who may view the resource.
     */
    public function mediaUsageUrl(string $field, ?HataUser $viewer): ?string
    {
        $resource = $this->mediaResource();

        if ($resource === null || $viewer === null || ! $resource->hasPage('edit') || ! $resource->allows('view', $viewer, $this)) {
            return null;
        }

        return $resource->getUrl('edit', ['record' => $this->getKey()]);
    }

    /**
     * Takes a file that is being deleted out of the field (a file field is emptied, a gallery loses the item, rich
     * text loses its images); a file field only a relation manager's own form declares loses the id. Runs inside the
     * delete's transaction, on the record read under a lock (`MediaUsage::forgetAll()`).
     */
    public function forgetMedia(string $field, int $mediaId): void
    {
        $resource = $this->mediaResource();
        $definition = $resource !== null ? ResourceForm::for($resource)->field($field) : null;

        if ($definition === null || ! $definition->holdsMedia()) {
            // a field only a relation manager's own form declares: an attribute without its definition
            if (! array_key_exists($field, $this->getAttributes())) {
                return;
            }

            $this->setAttribute($field, StoredValue::withoutMedia(null, $this->getAttribute($field), $mediaId));
        } elseif (ResourceForm::storageKey($definition) === null) {
            $this->setAttribute($field, $definition->withoutMedia($this->getAttribute($field), $mediaId));
        } else {
            // a field in a JSON column: the column with the key's value changed, the others kept
            $stored = [];
            ResourceForm::putStored($stored, $definition, $definition->withoutMedia(ResourceForm::recordValue($definition, $this), $mediaId), $this);
            $this->setAttribute(ResourceForm::storageColumn($definition), $stored[ResourceForm::storageColumn($definition)]);
        }

        if ($this->isDirty()) {
            $this->save();
        }
    }

    private function mediaResource(): ?Resource
    {
        return app(Resources::class)->forModel($this);
    }
}
