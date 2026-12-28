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
     * @var list<array{string, string}>|null
     */
    private ?array $references = null;

    public function __construct(private readonly DeleteOwnAccount $deleteAccount) {}

    /**
     * @return Builder<SignUp>
     */
    public function query(): Builder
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

            if ($user === null || $user->hasConfirmedEmail() || $this->query()->whereKey($signUp->getKey())->doesntExist() || $this->holdsSomething($user)) {
                return false;
            }

            $this->deleteAccount->handle($user);

            return true;
        });
    }

    /**
     * A role other than the one every new user gets, a permission of their own, or a row anywhere that names the user.
     */
    private function holdsSomething(HataUser $user): bool
    {
        if ($user->getRoleNames()->diff([config('hata.panel.default_role')])->isNotEmpty() || $user->permissions->isNotEmpty()) {
            return true;
        }

        return array_any($this->references(), fn (array $reference): bool => DB::table($reference[0])->where($reference[1], $user->getKey())->exists());
    }

    /**
     * Every column that points at the users: Hata's own, and by the database's foreign keys the site's and its packages'
     * (an order must not lose its buyer). Read once.
     *
     * @return list<array{string, string}> table and column
     */
    private function references(): array
    {
        if ($this->references !== null) {
            return $this->references;
        }

        $prefix = DB::getTablePrefix();
        $users = $prefix.(new (Hata::userModel()))->getTable();
        $references = [[(new Entry)->getTable(), 'author_id'], [(new Media)->getTable(), 'uploaded_by']];

        foreach (Schema::getTables(Schema::getCurrentSchemaListing()) as $table) {
            $name = substr($table['name'], strlen($prefix));

            if (! str_starts_with($table['name'], $prefix) || $name === (new SignUp)->getTable()) {
                continue;
            }

            foreach (Schema::getForeignKeys($name) as $key) {
                if ($key['foreign_table'] === $users && count($key['columns']) === 1) {
                    $references[] = [$name, $key['columns'][0]];
                }
            }
        }

        return $this->references = $references;
    }
}
