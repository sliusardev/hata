<?php

namespace Hata\Support\Media;

use Hata\Models\Media;

/**
 * The media files of one request, read together (bound `scoped`: one instance per request; resolve it per call,
 * never hold it). A form registers the ids its fields hold with `want()`, which runs no query; the first `many()` then
 * reads every registered id not read yet together with the ids it was asked for, in ONE query, and later asks for
 * those ids run none. So the media pickers a form mounts in one render (a slider's slides, a gallery, the record's
 * image) cost one query between them instead of one each. An id nobody registered costs a query of its own the
 * first time it is asked for, as before.
 *
 * A file is read once per request: what a request changes in a file after it was read here is not seen by a later ask
 * in the same request (the pickers read their files once, when they render).
 */
final class MediaLookup
{
    /**
     * Ids registered and not read yet.
     *
     * @var array<int, true>
     */
    private array $wanted = [];

    /**
     * Ids read: the file, or null when there is none.
     *
     * @var array<int, Media|null>
     */
    private array $loaded = [];

    /**
     * Registers ids to read with the next ask. No query.
     *
     * @param  iterable<int>  $ids
     */
    public function want(iterable $ids): void
    {
        foreach ($ids as $id) {
            if ($id > 0 && ! array_key_exists($id, $this->loaded)) {
                $this->wanted[$id] = true;
            }
        }
    }

    /**
     * The files of these ids that exist, keyed by id: one query for whatever was not read yet (with every registered
     * id), none when all were read.
     *
     * @param  list<int>  $ids
     * @return array<int, Media>
     */
    public function many(array $ids): array
    {
        $missing = array_values(array_filter($ids, fn (int $id): bool => $id > 0 && ! array_key_exists($id, $this->loaded)));

        if ($missing !== []) {
            $ask = array_values(array_unique([...$missing, ...array_keys($this->wanted)]));
            $found = Media::query()->whereKey($ask)->get()->keyBy('id');

            foreach ($ask as $id) {
                $this->loaded[$id] = $found->get($id);
                unset($this->wanted[$id]);
            }
        }

        $files = [];

        foreach ($ids as $id) {
            if (($this->loaded[$id] ?? null) !== null) {
                $files[$id] = $this->loaded[$id];
            }
        }

        return $files;
    }
}
