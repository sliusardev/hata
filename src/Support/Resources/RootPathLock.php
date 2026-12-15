<?php

namespace Hata\Support\Resources;

use Hata\Hata;
use Hata\Resources\Resources;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * The short lock that keeps the root one address space under concurrent saves. A path is unique per table through its
 * unique index (`Resource::pathIndex()`), but the root is shared by every root owner of a language (content's types at
 * the root, the site's resources there, a module's root source): two saves that take `/about` at once, as a page and
 * as a record of another table (or of a second root content type), would each pass the check and both commit. While a
 * language's root has more than one owner, a save that writes a path there first holds a lock named by the language
 * and the path's first segment (`/about/team` and `/about` share one), on Laravel's atomic cache locks of the default
 * cache store, the store the media locks use (one store shared by web, queue and CLI; never `array` in production).
 * The lock lasts until the record connection's transaction commits or rolls back, so the second save checks the path
 * only after the first is written.
 *
 * Cost: nothing for a language whose root has one owner (a site with only pages at the root), read in memory. Else
 * one cache lock and its release per save that writes a root path (`ResourcePaths::beforeSave()`, `saving()`), and one
 * more per slug suffixed onto another first segment. A save that waits longer than `$waitSeconds` is refused with a
 * `slug` error; a lock never released (a process that died) expires after `SECONDS`.
 *
 * A module's root source that writes its own paths may take the same lock in its save's transaction (`hold()`).
 */
final class RootPathLock
{
    /**
     * How long a lock lives at most, in seconds, when its process never releases it.
     */
    public const int SECONDS = 30;

    /**
     * How long a save waits for another save's lock before it is refused, in seconds.
     */
    public int $waitSeconds = 5;

    /**
     * The locks this process holds, by name, until their transaction ends.
     *
     * @var array<string, Lock>
     */
    private array $held = [];

    public function __construct(private readonly Resources $resources) {}

    /**
     * Whether the language's root has more than one owner: the resources at the root (`Resources::atRoot()`, content's
     * types among them) and the modules' sources that claim the root. In memory.
     */
    public function isShared(string $locale): bool
    {
        $owners = count($this->resources->atRoot($locale));

        if ($owners > 1) {
            return true;
        }

        foreach (Hata::publicSources()->atRoot($locale) as $source) {
            if ($source->key !== ResourceSource::KEY && ++$owners > 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Holds the lock of the path's first segment in the language until the transaction of `$record`'s connection
     * ends (released at once outside a transaction). True when it was taken now, false when this process holds it
     * already (a save that moves records below takes no lock twice).
     *
     * @throws ValidationException keyed `slug` when another save holds it longer than `$waitSeconds`
     */
    public function hold(Model $record, string $locale, string $path): bool
    {
        $name = self::name($locale, $path);

        if (isset($this->held[$name])) {
            return false;
        }

        $lock = Cache::lock($name, self::SECONDS);

        try {
            $lock->block($this->waitSeconds);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['slug' => __('hata::resources.form.address.busy')]);
        }

        $this->held[$name] = $lock;
        $release = function () use ($name, $lock): void {
            if (($this->held[$name] ?? null) === $lock) {
                unset($this->held[$name]);
                $lock->release();
            }
        };
        $connection = $record->getConnection();

        if ($connection->transactionLevel() === 0) {
            $release();

            return true;
        }

        // Laravel runs these on the last open transaction of any connection: a model on another connection whose
        // save nests the default one's lets the lock go when the nested one commits, just before its own commit.
        $connection->afterCommit($release);
        $connection->afterRollBack($release);

        return true;
    }

    /**
     * Whether this process holds the lock of the path's first segment in the language.
     */
    public function holds(string $locale, string $path): bool
    {
        return isset($this->held[self::name($locale, $path)]);
    }

    /**
     * The lock's name: the language and the path's first segment (hashed: a segment may be long).
     */
    public static function name(string $locale, string $path): string
    {
        return 'hata:root-path:'.$locale.':'.sha1(explode('/', $path, 2)[0]);
    }
}
