<?php

namespace Hata\Policies;

use Hata\Contracts\HataUser;
use Hata\Models\Media;

/**
 * Permission checks for the media library.
 */
class MediaPolicy
{
    public function viewAny(HataUser $actor): bool
    {
        return $actor->can('media.view');
    }

    public function create(HataUser $actor): bool
    {
        return $actor->can('media.upload');
    }

    public function update(HataUser $actor, Media $media): bool
    {
        return $actor->can('media.edit');
    }

    public function delete(HataUser $actor, Media $media): bool
    {
        return $actor->can('media.delete');
    }

    public function manageFolders(HataUser $actor): bool
    {
        return $actor->can('media.edit');
    }

    /**
     * Run the optimization of existing files.
     */
    public function optimize(HataUser $actor): bool
    {
        return $actor->can('media.edit');
    }

    /**
     * Move files between the local disk and the cloud disk.
     */
    public function moveToDisk(HataUser $actor): bool
    {
        return $actor->can('media.edit');
    }

    public function deleteFolders(HataUser $actor): bool
    {
        return $actor->can('media.edit') && $actor->can('media.delete');
    }
}
