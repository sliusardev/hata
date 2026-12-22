<?php

namespace Hata\Redirects;

use Closure;
use Hata\Models\UrlRedirect;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Redirects in bulk, for the admin's "Paste a list" and for a site's import commands. One redirect is an `UrlRedirect`,
 * which keeps the same rules when it is saved.
 */
final class Redirects
{
    private const int CHUNK = 500;

    /**
     * What `put()` would do, with nothing stored.
     *
     * @param  array<array-key, string|array{string, string}>  $pairs  old => new, or a list of `[old, new]`
     */
    public function check(array $pairs): RedirectList
    {
        return $this->read($pairs)[0];
    }

    /**
     * Adds the pairs that can be added. An old address that has a redirect already keeps it, switched on or off, so a
     * command may run again. A few queries for every 500 pairs.
     *
     * @param  array<array-key, string|array{string, string}>  $pairs  old => new, or a list of `[old, new]`
     */
    public function put(array $pairs): RedirectList
    {
        return self::alone(function () use ($pairs): RedirectList {
            [$list, $graph, $new] = $this->read($pairs);

            $now = now();

            foreach (array_chunk($new, self::CHUNK) as $chunk) {
                UrlRedirect::query()->insert(array_map(fn (UrlRedirect $redirect): array => [
                    ...$redirect->getAttributes(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }

            $graph->storeMoved();

            return $list;
        });
    }

    /**
     * Runs a change of the redirects under their lock, in a transaction.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public static function alone(Closure $change): mixed
    {
        return Cache::lock('hata:redirects', 120)->block(10, fn (): mixed => DB::transaction($change));
    }

    /**
     * The active redirect for an address: the one with its query, else the one for its path. One query.
     */
    public function find(OldAddress $address): ?UrlRedirect
    {
        $found = UrlRedirect::query()->whereIn('source_hash', $address->keys())->where('is_active', true)->get()->keyBy('source_hash');

        return $found->get($address->hash()) ?? $found->first();
    }

    /**
     * @param  array<array-key, string|array{string, string}>  $pairs
     * @return array{RedirectList, RedirectGraph, list<UrlRedirect>}
     */
    private function read(array $pairs): array
    {
        $texts = $parsed = $problems = $states = $sources = $targets = $new = [];

        foreach ($pairs as $old => $pair) {
            [$source, $target] = is_array($pair) ? $pair : [(string) $old, $pair];
            $row = count($texts);
            $texts[] = [$source, $target];

            try {
                $parsed[$row] = [OldAddress::parse($source), NewAddress::parse($target)];
                $sources[] = $parsed[$row][0];
                $targets[] = $parsed[$row][1]->asOld();
            } catch (InvalidAddress $refused) {
                $states[$row] = RowState::Wrong;
                $problems[$row] = $refused->text();
            }
        }

        $graph = new RedirectGraph($sources, array_values(array_filter($targets)));

        foreach ($parsed as $row => [$source, $target]) {
            try {
                if ($graph->has($source)) {
                    throw new InvalidAddress('repeated', 'source');
                }

                $graph->add($redirect = new UrlRedirect, $source, $target);
                $new[] = $redirect;
            } catch (InvalidAddress $refused) {
                $states[$row] = $refused->reason === 'repeated' ? RowState::Repeated : RowState::Wrong;
                $problems[$row] = $refused->text();
            }
        }

        $rows = [];

        foreach ($texts as $row => [$source, $target]) {
            $rows[] = new RedirectRow($source, $target, $states[$row] ?? RowState::Added, $problems[$row] ?? null);
        }

        return [new RedirectList($rows), $graph, $new];
    }
}
