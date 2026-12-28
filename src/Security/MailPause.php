<?php

namespace Hata\Security;

use Closure;
use Hata\Channels\ChannelMail;
use Hata\Channels\LetterMail;
use Hata\Contracts\HataUser;
use Hata\Enums\DeliveryStatus;
use Hata\Models\ChannelDelivery;
use Hata\Models\HeldMail;
use Hata\Models\Setting;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The pause of the site's mail (docs/specs/security.md, "The pause of the mail"). Its state is a site setting: clearing the
 * cache does not end it, and a page reads it without a query of its own.
 */
final class MailPause
{
    public const string SETTING = 'mail_paused';

    /**
     * The kind of a letter without a class: `Mail::raw()`, a view.
     */
    public const string OTHER = 'other';

    private int $letThrough = 0;

    public function __construct(private readonly SiteSettings $settings, private readonly SecurityLog $log) {}

    /**
     * For a page: from the site's settings as this process has read them.
     */
    public function isOn(): bool
    {
        return $this->state() !== null;
    }

    /**
     * For whoever is about to send: from the table, so a process that has run for hours sees it at once.
     */
    public function isOnNow(): bool
    {
        try {
            return Setting::query()->where('key', self::SETTING)->exists();
        } catch (QueryException) {
            return $this->isOn();
        }
    }

    /**
     * Since when, and the id of who paused it (null: a command).
     *
     * @return array{since: Carbon, by: int|string|null}|null
     */
    public function state(): ?array
    {
        $state = $this->settings->value(self::SETTING);

        return is_array($state) && $state !== [] ? ['since' => Carbon::createFromTimestamp((int) ($state['since'] ?? 0)), 'by' => $state['by'] ?? null] : null;
    }

    /**
     * False when it is paused already.
     */
    public function on(?HataUser $by): bool
    {
        if ($this->isOnNow()) {
            return false;
        }

        $this->settings->putStoredOnly([self::SETTING => ['since' => now()->getTimestamp(), 'by' => $by?->getKey()]]);
        $this->log->add(SecurityEventType::MailPaused, $by);

        return true;
    }

    /**
     * Ends the pause: what waits is sent by `hata:mail-release`, but for these kinds, which are deleted. False when it is
     * not paused, and then nothing is deleted: somebody else has just resumed it, and chose otherwise.
     *
     * @param  list<string>  $dropKinds  keys of `waiting()`
     */
    public function off(?HataUser $by, array $dropKinds = []): bool
    {
        $dropped = DB::transaction(function () use ($dropKinds): ?int {
            // the second of two admins waits here, and finds nothing
            if (Setting::query()->where('key', self::SETTING)->lockForUpdate()->first() === null) {
                return null;
            }

            $dropped = $dropKinds === [] ? 0 : $this->drop($dropKinds);
            $this->settings->putStoredOnly([self::SETTING => null]);
            // nobody could confirm meanwhile: the days until an unconfirmed account is deleted start anew
            UnconfirmedAccounts::query()->update(['updated_at' => now()]);

            return $dropped;
        });

        if ($dropped === null) {
            return false;
        }

        $this->log->add(SecurityEventType::MailResumed, $by, $dropped === 0 ? [] : ['deleted' => $dropped]);

        return true;
    }

    /**
     * How many letters wait, by kind, the most first: the held ones, and the deliveries of the email channel under the
     * class their letter would have.
     *
     * @return array<string, int>
     */
    public function waiting(): array
    {
        $kinds = self::byKind(HeldMail::waiting());

        foreach ([ChannelMail::class, LetterMail::class] as $kind) {
            $count = self::deliveries($kind)->count();

            if ($count > 0) {
                $kinds[$kind] = ($kinds[$kind] ?? 0) + $count;
            }
        }

        arsort($kinds);

        return $kinds;
    }

    /**
     * How many could not be sent and are not tried again, by kind.
     *
     * @return array<string, int>
     */
    public function failed(): array
    {
        return self::byKind(HeldMail::query()->whereNotNull('failed_at'));
    }

    /**
     * Sends the failed letters once more, from the first attempt. How many.
     */
    public function retryFailed(): int
    {
        return HeldMail::query()->whereNotNull('failed_at')
            ->update(['failed_at' => null, 'claimed_at' => null, 'release_at' => null, 'attempts' => 0, 'error' => null, 'response_code' => null]);
    }

    /**
     * How many were deleted.
     */
    public function deleteFailed(): int
    {
        return HeldMail::query()->whereNotNull('failed_at')->toBase()->delete();
    }

    /**
     * The name of a kind in the current language; the class's short name for one Hata does not know.
     */
    public static function label(string $kind): string
    {
        return match (true) {
            is_a($kind, VerifyEmail::class, true) => (string) __('hata::security.mail.kinds.confirmation'),
            is_a($kind, ResetPassword::class, true) => (string) __('hata::security.mail.kinds.reset'),
            $kind === ChannelMail::class => (string) __('hata::security.mail.kinds.form'),
            $kind === LetterMail::class => (string) __('hata::security.mail.kinds.outgoing'),
            $kind === self::OTHER => (string) __('hata::security.mail.kinds.other'),
            default => class_basename($kind),
        };
    }

    /**
     * Runs the callback, whose letters go though the mail is paused: the test letter of the Email settings. Only for what
     * nobody outside can start.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function letThrough(Closure $callback): mixed
    {
        $this->letThrough++;

        try {
            return $callback();
        } finally {
            $this->letThrough--;
        }
    }

    /**
     * Whether a letter sent at this moment is to be held.
     */
    public function holds(): bool
    {
        return $this->letThrough === 0 && $this->isOnNow();
    }

    /**
     * @param  list<string>  $kinds
     */
    private function drop(array $kinds): int
    {
        $dropped = HeldMail::waiting()->whereIn('kind', $kinds)->toBase()->delete();

        foreach (array_intersect([ChannelMail::class, LetterMail::class], $kinds) as $kind) {
            $dropped += self::deliveries($kind)->update(['status' => DeliveryStatus::Failed, 'error' => 'hata::inbox.errors.mail_dropped']);
        }

        return $dropped;
    }

    /**
     * The waiting deliveries whose letter is of this class: one declared in code is a `LetterMail`.
     *
     * @return Builder<ChannelDelivery>
     */
    private static function deliveries(string $kind): Builder
    {
        $waiting = ChannelDelivery::waitingForMail();

        return $kind === LetterMail::class ? $waiting->whereNotNull('outgoing') : $waiting->whereNull('outgoing');
    }

    /**
     * @param  Builder<HeldMail>  $letters
     * @return array<string, int>
     */
    private static function byKind(Builder $letters): array
    {
        return array_map(intval(...), $letters->toBase()->groupBy('kind')->orderBy('kind')->selectRaw('kind, count(*) as letters')->pluck('letters', 'kind')->all());
    }
}
