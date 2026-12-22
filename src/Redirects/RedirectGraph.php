<?php

namespace Hata\Redirects;

use Hata\Models\UrlRedirect;

/**
 * The redirects that touch the ones being saved, held in memory so a list of thousands is checked in a few queries. It
 * keeps every redirect one hop long: a target that is redirected itself is replaced by where that leads, and what
 * pointed at a new source follows it.
 */
final class RedirectGraph
{
    private const int CHUNK = 500;

    /**
     * By the source's hash; null where none is stored.
     *
     * @var array<string, UrlRedirect|null>
     */
    private array $bySource = [];

    /**
     * The active ones, by the hash of the target's path, then by the source's.
     *
     * @var array<string, array<string, UrlRedirect>>
     */
    private array $byTarget = [];

    /**
     * Stored redirects whose target changed, by id.
     *
     * @var array<int, UrlRedirect>
     */
    private array $moved = [];

    /**
     * @param  list<OldAddress>  $sources  the ones about to be added
     * @param  list<OldAddress>  $targets  and where they lead on this site
     * @param  int|null  $except  the redirect being edited: what is stored of it does not count
     */
    public function __construct(array $sources, array $targets, private readonly ?int $except = null)
    {
        $keys = array_map(fn (OldAddress $source): string => $source->hash(), $sources);

        foreach ($targets as $target) {
            array_push($keys, ...$target->keys());
        }

        $this->load($keys);

        $paths = array_unique(array_map(fn (OldAddress $source): string => $source->pathHash(), $sources));

        foreach (array_chunk($paths, self::CHUNK) as $chunk) {
            foreach (UrlRedirect::query()->where('is_active', true)->whereIn('target_path_hash', $chunk)->get() as $redirect) {
                if ($redirect->id !== $this->except) {
                    $this->hold($this->bySource[$redirect->source_hash] ?? $redirect);
                }
            }
        }
    }

    public function has(OldAddress $source): bool
    {
        return $this->find($source->hash()) !== null;
    }

    /**
     * Adds an active redirect and settles its target and those of the redirects that led to its source.
     *
     * @throws InvalidAddress when it would go round in a circle; nothing is changed then
     */
    public function add(UrlRedirect $redirect, OldAddress $source, NewAddress $target): void
    {
        if ($target->asOld()?->hash() === $source->hash()) {
            throw new InvalidAddress('same', 'target');
        }

        $redirect->fill(['source' => $source->text(), 'target' => $this->follow($source, $target)->text])->index();

        $this->bySource[$redirect->source_hash] = $redirect;

        try {
            $followers = [];

            foreach ($this->byTarget[$source->pathHash()] ?? [] as $follower) {
                $led = NewAddress::parse($follower->target);
                $leads = $this->follow(OldAddress::parse($follower->source), $led);

                if ($leads->text !== $led->text) {
                    $followers[] = [$follower, $leads];
                }
            }
        } catch (InvalidAddress $refused) {
            $this->bySource[$redirect->source_hash] = null;

            throw $refused;
        }

        foreach ($followers as [$follower, $leads]) {
            unset($this->byTarget[(string) $follower->target_path_hash][$follower->source_hash]);
            $this->hold($follower->fill(['target' => $leads->text])->index());

            if ($follower->exists) {
                $this->moved[$follower->id] = $follower;
            }
        }

        $this->hold($redirect);
    }

    /**
     * Stores the new targets of the redirects that followed.
     */
    public function storeMoved(): void
    {
        foreach (array_chunk($this->moved, self::CHUNK) as $chunk) {
            UrlRedirect::query()->upsert(
                array_map(fn (UrlRedirect $redirect): array => $redirect->getAttributes(), $chunk),
                ['id'],
                ['target', 'target_path_hash', 'search_index'],
            );
        }
    }

    /**
     * Where a redirect from `$source` to `$target` ends, read as a visitor's browser would go.
     *
     * @throws InvalidAddress
     */
    private function follow(OldAddress $source, NewAddress $target): NewAddress
    {
        $seen = [$source->hash() => true];

        while (($address = $target->asOld()) !== null) {
            $next = null;

            foreach ($address->keys() as $key) {
                if (isset($seen[$key])) {
                    throw new InvalidAddress('loop', 'target');
                }

                $next = $this->find($key);

                if ($next?->is_active) {
                    break;
                }

                $next = null;
            }

            if ($next === null) {
                break;
            }

            $seen[$next->source_hash] = true;
            $target = $next->targetFor($address);
        }

        return $target;
    }

    private function find(string $hash): ?UrlRedirect
    {
        if (! array_key_exists($hash, $this->bySource)) {
            $this->load([$hash]);
        }

        return $this->bySource[$hash];
    }

    private function hold(UrlRedirect $redirect): void
    {
        $this->bySource[$redirect->source_hash] = $redirect;

        if ($redirect->target_path_hash !== null) {
            $this->byTarget[$redirect->target_path_hash][$redirect->source_hash] = $redirect;
        }
    }

    /**
     * @param  list<string>  $hashes
     */
    private function load(array $hashes): void
    {
        foreach (array_chunk(array_values(array_unique($hashes)), self::CHUNK) as $chunk) {
            $this->bySource += array_fill_keys($chunk, null);

            foreach (UrlRedirect::query()->whereIn('source_hash', $chunk)->get() as $redirect) {
                if ($redirect->id !== $this->except) {
                    $this->bySource[$redirect->source_hash] = $redirect;
                }
            }
        }
    }
}
