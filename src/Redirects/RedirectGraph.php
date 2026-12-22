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
     * Whether a page opens at a redirected address, by the source's hash.
     *
     * @var array<string, bool>
     */
    private array $opens = [];

    /**
     * @param  list<OldAddress>  $sources  the ones about to be added
     * @param  list<OldAddress>  $targets  and where they lead on this site
     * @param  int|null  $except  the redirect being edited: what is stored of it does not count
     */
    public function __construct(array $sources, array $targets, private readonly ?int $except = null)
    {
        $keys = array_map(fn (OldAddress $source): string => $source->hash(), $sources);

        foreach ($targets as $target) {
            array_push($keys, ...array_keys(self::ways($target)));
        }

        // and where those lead, until nothing new comes up, so a long list never asks for them one by one
        while ($keys !== []) {
            $keys = array_merge(...array_map(function (UrlRedirect $redirect): array {
                $address = NewAddress::parse($redirect->target)->asOld();

                return $address === null ? [] : array_keys(self::ways($address));
            }, $this->load($keys)));
        }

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
     * Stores the new targets of the redirects that followed. One changed or deleted meanwhile is left as it is.
     */
    public function storeMoved(): void
    {
        foreach ($this->moved as $id => $redirect) {
            UrlRedirect::query()->whereKey($id)->where('target', $redirect->getRawOriginal('target'))->update([
                'target' => $redirect->target,
                'target_path_hash' => $redirect->target_path_hash,
                'search_index' => $redirect->search_index,
            ]);
        }
    }

    /**
     * Where a redirect from `$source` to `$target` ends, read as a visitor's browser would go. It stops at an address where a page opens
     * now, since the redirect from there does not run; a circle through it is refused all the same, for the
     * day the page is gone.
     *
     * @throws InvalidAddress
     */
    private function follow(OldAddress $source, NewAddress $target): NewAddress
    {
        $seen = [$source->hash() => true];
        $stop = null;

        while (($address = $target->asOld()) !== null) {
            $next = null;

            foreach (self::ways($address) as $key => $way) {
                if (isset($seen[$key])) {
                    throw new InvalidAddress('loop', 'target');
                }

                $found = $this->find($key);

                if ($found?->is_active) {
                    $next = $found;
                    $address = $way;

                    break;
                }
            }

            if ($next === null) {
                break;
            }

            if ($stop === null && $this->opens($next)) {
                $stop = $target;
            }

            $seen[$next->source_hash] = true;
            $target = $next->targetFor($address);
        }

        return $stop ?? $target;
    }

    /**
     * The hashes a visitor of the address is looked up by, each with the address it stands for: the address itself, then
     * the one its language's prefix sends it to.
     *
     * @return array<string, OldAddress>
     */
    private static function ways(OldAddress $address): array
    {
        $prefixed = $address->withLanguagePrefix();

        return array_fill_keys($address->keys(), $address) + array_fill_keys($prefixed->keys(), $prefixed);
    }

    /**
     * Asked only for a redirect that another one leads to.
     */
    private function opens(UrlRedirect $redirect): bool
    {
        return $this->opens[$redirect->source_hash] ??= app(LivingPages::class)->hides(OldAddress::parse($redirect->source));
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
     * Reads the redirects of the hashes not read yet and returns the ones found.
     *
     * @param  list<string>  $hashes
     * @return list<UrlRedirect>
     */
    private function load(array $hashes): array
    {
        $found = [];
        $hashes = array_filter(array_unique($hashes), fn (string $hash): bool => ! array_key_exists($hash, $this->bySource));

        foreach (array_chunk(array_values($hashes), self::CHUNK) as $chunk) {
            $this->bySource += array_fill_keys($chunk, null);

            foreach (UrlRedirect::query()->whereIn('source_hash', $chunk)->get() as $redirect) {
                if ($redirect->id !== $this->except) {
                    $this->bySource[$redirect->source_hash] = $redirect;
                    $found[] = $redirect;
                }
            }
        }

        return $found;
    }
}
