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
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public static function run(Model $model, Closure $callback): mixed
    {
        $connection = $model->getConnection();

        if ($connection->getName() === DB::connection()->getName()) {
            return $connection->transaction($callback);
        }

        return $connection->transaction(fn (): mixed => DB::transaction($callback));
    }
}
