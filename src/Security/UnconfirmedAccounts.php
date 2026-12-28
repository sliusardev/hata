<?php

namespace Hata\Security;

use Hata\Actions\Users\DeleteOwnAccount;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\SignUp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The accounts that signed up themselves, had to confirm an email and never confirmed any. One is deleted only when it
 * is certain that nothing hangs on it.
 */
final class UnconfirmedAccounts
{
    /**
     * @var list<array{string, string, string}>|null
     */
    private ?array $references = null;

    public function __construct(private readonly DeleteOwnAccount $deleteAccount) {}

    /**
     * @return Builder<SignUp>
     */
    public static function query(): Builder
    {
        return SignUp::query()->where('must_confirm', true)->whereNull('confirmed_at');
    }

    /**
     * Deletes the account as its owner would, asking everything again under a lock: the person may be following the
     * link right now. False when it stays.
     *
     * @throws ProtectedActionException when a record refuses to let the user go
     */
    public function delete(SignUp $signUp): bool
    {
        return DB::transaction(function () use ($signUp): bool {
            $user = Hata::userModel()::query()->lockForUpdate()->find($signUp->user_id);

            if ($user === null || $user->hasConfirmedEmail() || self::query()->whereKey($signUp->getKey())->doesntExist() || $this->holdsSomething($user)) {
                return false;
            }

            $this->deleteAccount->handle($user);

            return true;
        });
    }

    /**
     * A role other than the one every new user gets, or a permission of their own.
     */
    public static function isStaff(HataUser $user): bool
    {
        return $user->getRoleNames()->diff([config('hata.panel.default_role')])->isNotEmpty() || $user->permissions->isNotEmpty();
    }

    /**
     * Staff, or a row anywhere that names the user.
     */
    private function holdsSomething(HataUser $user): bool
    {
        return self::isStaff($user)
            || array_any($this->references(), fn (array $reference): bool => DB::table($reference[0])->where($reference[1], $user->getAttribute($reference[2]))->exists());
    }

    /**
     * Every column that points at the users: Hata's own, and by the database's foreign keys the site's and its packages'
     * (an order must not lose its buyer). Of a key of several columns the one that holds the user's id. Read once.
     *
     * @return list<array{string, string, string}> table, column, and the column of the users it points at
     */
    private function references(): array
    {
        if ($this->references !== null) {
            return $this->references;
        }

        $prefix = DB::getTablePrefix();
        $user = new (Hata::userModel());
        $users = $prefix.$user->getTable();
        $id = $user->getKeyName();
        $references = [[(new Entry)->getTable(), 'author_id', $id], [(new Media)->getTable(), 'uploaded_by', $id]];

        foreach (Schema::getTables(Schema::getCurrentSchemaListing()) as $table) {
            $name = substr($table['name'], strlen($prefix));

            if (! str_starts_with($table['name'], $prefix) || $name === (new SignUp)->getTable()) {
                continue;
            }

            foreach (Schema::getForeignKeys($name) as $key) {
                if ($key['foreign_table'] === $users) {
                    $at = (int) array_search($id, $key['foreign_columns'], true);
                    $references[] = [$name, $key['columns'][$at], $key['foreign_columns'][$at] ?: $id];
                }
            }
        }

        return $this->references = $references;
    }
}
