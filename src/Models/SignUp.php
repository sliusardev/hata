<?php

namespace Hata\Models;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Security\SecurityLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A user who signed up themselves. Whoever has no row (made by an admin, a command, or before the table) is never asked
 * to confirm the email. `confirmed_at` is the first time any address of theirs was confirmed, so a later change of the
 * address does not make the account look like one that never was. `updated_at` is the last letter's reason: the sign-up
 * or a corrected address.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $ip as `SecurityLog::address()` writes it; emptied after 30 days
 * @property bool $must_confirm
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'ip', 'must_confirm', 'confirmed_at'])]
class SignUp extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'must_confirm' => 'boolean', 'confirmed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Authenticatable&HataUser, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(Hata::userModel());
    }

    /**
     * `confirmed`, `unconfirmed` or `not_asked`.
     */
    public function state(): string
    {
        return match (true) {
            $this->confirmed_at !== null => 'confirmed',
            $this->must_confirm => 'unconfirmed',
            default => 'not_asked',
        };
    }

    /**
     * Writes down a user who has just signed up, inside the transaction that made them. Nobody is let in unconfirmed for
     * a row that failed; without the switch the row is not worth the sign-up.
     */
    public static function record(HataUser $user, ?string $ip): void
    {
        $mustConfirm = config('hata.panel.registration_confirms_email') === true;
        $address = SecurityLog::address($ip);
        $create = fn (): self => self::query()->create(['user_id' => $user->getKey(), 'ip' => $address === '' ? null : $address, 'must_confirm' => $mustConfirm]);

        $mustConfirm ? $create() : self::quietly($create);
    }

    /**
     * Whether the user has to confirm an email before entering. A table that is not there (the site is not migrated yet)
     * locks nobody out.
     */
    public static function asksToConfirm(HataUser $user): bool
    {
        return self::quietly(fn (): bool => self::query()->where('user_id', $user->getKey())->where('must_confirm', true)->exists()) ?? false;
    }

    /**
     * The user has confirmed an address, now or before.
     */
    public static function confirmed(HataUser $user): void
    {
        self::quietly(fn (): int => self::query()->where('user_id', $user->getKey())->whereNull('confirmed_at')->toBase()->update(['confirmed_at' => now()]));
    }

    /**
     * In a transaction of its own (a savepoint inside another), since PostgreSQL gives up the whole one after an error.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T|null
     */
    private static function quietly(Closure $callback): mixed
    {
        try {
            return DB::transaction($callback);
        } catch (Throwable $exception) {
            // never the exception's own text: it may hold the store's address and password
            Log::warning('The table of sign-ups could not be used.', ['exception' => $exception::class]);

            return null;
        }
    }
}
