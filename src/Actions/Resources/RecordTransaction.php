<?php

namespace Hata\Actions\Resources;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The transaction of a resource's save or delete: on the model's own connection, so a model on another database is
 * written atomically and its rows locked inside it; when that is not the default connection, the default one's
 * transaction (Hata's media usages) runs nested inside it, committed just before it.
 *
 * @internal
 */
final class RecordTransaction
{
    /**
     * Runs the callback in the record's transaction and, given `$afterCommit`, calls that once the model connection's
     * transaction committed (inside an outer one, once that one did; never on a rollback). It is registered on the
     * model's transaction after the default connection's nested one returned: Laravel attaches an `afterCommit()` to
     * the last pending transaction of any connection, so one registered inside the nested transaction would run when
     * that commits, before the model's own commit and even when that rolls back.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @param  (Closure(): void)|null  $afterCommit
     * @return TResult
     */
    public static function run(Model $model, Closure $callback, ?Closure $afterCommit = null): mixed
    {
        $connection = $model->getConnection();
        $nested = $connection->getName() === DB::connection()->getName() ? $callback : fn (): mixed => DB::transaction($callback);

        return $connection->transaction(function () use ($connection, $nested, $afterCommit): mixed {
            $result = $nested();

            if ($afterCommit !== null) {
                $connection->afterCommit($afterCommit);
            }

            return $result;
        });
    }
}
