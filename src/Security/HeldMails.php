<?php

namespace Hata\Security;

use Closure;
use Hata\Models\ChannelDelivery;
use Hata\Models\HeldMail;
use Hata\Notifications\Notification;
use Hata\Support\Permissions\UsersWithPermission;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\File;
use Symfony\Component\Mime\Part\TextPart;
use Throwable;

/**
 * The letters of a pause: held, sent after it, deleted when they are too old (docs/specs/security.md).
 */
final class HeldMails
{
    /**
     * Minutes to the next attempt after the first failure, the second, …; one more failure is the last.
     *
     * @var list<int>
     */
    public const array RETRY_MINUTES = [1, 5, 30, 120, 720];

    /**
     * A letter claimed this long ago belongs to a process that was killed.
     */
    private const int CLAIM_MINUTES = 10;

    /**
     * How long `release()` starts new ones: the command runs every minute.
     */
    private const int RUN_SECONDS = 50;

    private const int DAYS = 14;

    public function __construct(private readonly MailPause $pause) {}

    /**
     * Stores a letter as it is about to leave. The row belongs to the caller's transaction: rolled back, the letter is gone.
     *
     * @param  array<string, mixed>  $data  the mailer's, from `MessageSending`
     *
     * @throws LetterNotHeld
     */
    public function hold(Email $message, array $data): void
    {
        $class = $data['__laravel_notification'] ?? $data['__laravel_mailable'] ?? '';
        $kind = is_string($class) && class_exists($class) && ! str_contains($class, '@anonymous') && strlen($class) <= 191 ? $class : MailPause::OTHER;

        try {
            $mailer = (string) ($data['mailer'] ?? '');

            if (config("mail.mailers.{$mailer}") === null) {
                throw new LogicException('A mailer made on the fly cannot be found again.');
            }

            self::readFiles($message);

            HeldMail::query()->create([
                'kind' => $kind,
                'recipients' => array_map(fn (Address $address): string => $address->getAddress(), [...$message->getTo(), ...$message->getCc(), ...$message->getBcc()]),
                'subject' => (string) $message->getSubject(),
                'message' => serialize($message),
                'mailer' => $mailer,
                'expires_at' => self::expiry($kind),
            ]);
        } catch (Throwable $exception) {
            // never its text: it may hold the letter
            Log::warning('The mail is paused, and a letter could not be held.', ['kind' => $kind, 'exception' => $exception::class]);

            throw new LetterNotHeld('The mail is paused, and the letter could not be held.');
        }
    }

    /**
     * Sends what waits, the oldest first, as many as go in a minute; none while the mail is paused. How many were sent.
     */
    public function release(): int
    {
        if ($this->pause->isOnNow()) {
            return 0;
        }

        ChannelDelivery::waitingForMail()->update(['next_attempt_at' => now(), 'error' => null]);
        $this->deleteExpired();
        // it may have gone: twice is worse than a line that says so
        HeldMail::query()->whereNull('failed_at')->where('claimed_at', '<=', now()->subMinutes(self::CLAIM_MINUTES))
            ->update(['failed_at' => now(), 'error' => 'hata::security.mail.interrupted']);

        $sent = 0;
        $end = now()->addSeconds(self::RUN_SECONDS);

        foreach (self::due()->orderBy('id')->limit(max(1, (int) config('hata.security.mails_per_minute')))->pluck('id') as $id) {
            if (now()->greaterThanOrEqualTo($end) || $this->pause->isOnNow()) {
                break;
            }

            try {
                $sent += (int) $this->send($id);
            } catch (Throwable $exception) {
                Log::warning('A held letter could not be handled.', ['letter' => $id, 'exception' => $exception::class]);
            }
        }

        return $sent;
    }

    /**
     * Deletes the letters older than 14 days, and tells the bell of those whose turn is tomorrow. Runs once a day, so a
     * letter is told of once. How many were deleted.
     */
    public function prune(): int
    {
        $this->deleteExpired();
        $deleted = HeldMail::query()->where('created_at', '<=', now()->subDays(self::DAYS))->toBase()->delete();
        $tomorrow = HeldMail::query()->where('created_at', '<=', now()->subDays(self::DAYS - 1))->count();

        if ($tomorrow > 0) {
            $this->tell($tomorrow);
        }

        return $deleted;
    }

    /**
     * Marks the letter, sends it, deletes it: whoever does not get to mark it does not send it, and one whose process died
     * between the first and the last is not sent again.
     */
    private function send(int $id): bool
    {
        $claimed = self::due()->whereKey($id)->toBase()->increment('attempts', 1, ['claimed_at' => now()]);
        $letter = $claimed === 1 ? HeldMail::query()->find($id) : null;

        if ($letter === null) {
            return false;
        }

        try {
            $message = unserialize($letter->message);
        } catch (Throwable) {
            $message = null;
        }

        if (! $message instanceof Email) {
            // `APP_KEY` was changed
            $letter->update(['claimed_at' => null, 'failed_at' => now(), 'error' => 'hata::security.mail.unreadable']);

            return false;
        }

        try {
            // past `MessageSending`: its listeners had their say when the letter was held
            $sent = Mail::mailer($letter->mailer)->getSymfonyTransport()->send($message, Envelope::create($message));
        } catch (Throwable $exception) {
            $this->fail($letter, $exception);

            return false;
        }

        $letter->delete();

        if ($sent !== null) {
            event(new MessageSent(new SentMessage($sent), ['mailer' => $letter->mailer]));
        }

        return true;
    }

    private function fail(HeldMail $letter, Throwable $exception): void
    {
        $minutes = self::RETRY_MINUTES[$letter->attempts - 1] ?? null;
        $code = $exception instanceof TransportExceptionInterface && $exception->getCode() > 0 && $exception->getCode() <= 65535 ? $exception->getCode() : null;

        $letter->update([
            'claimed_at' => null,
            'release_at' => $minutes === null ? null : now()->addMinutes($minutes),
            'failed_at' => $minutes === null ? now() : null,
            'error' => $code === null ? 'hata::inbox.errors.mail' : 'hata::inbox.errors.mail_refused',
            'response_code' => $code,
        ]);
        Log::warning('A held letter could not be sent.', ['letter' => $letter->id, 'attempt' => $letter->attempts, 'exception' => $exception::class]);
    }

    /**
     * @return Builder<HeldMail>
     */
    private static function due(): Builder
    {
        return HeldMail::waiting()->where(fn (Builder $query) => $query->whereNull('release_at')->orWhere('release_at', '<=', now()));
    }

    private function deleteExpired(): void
    {
        HeldMail::query()->whereNull('claimed_at')->where('expires_at', '<=', now())->toBase()->delete();
    }

    /**
     * When the link in a letter of Laravel's dies: sent later it would only confuse.
     */
    private static function expiry(string $kind): ?Carbon
    {
        $broker = config('fortify.passwords') ?? config('auth.defaults.passwords');
        $minutes = match (true) {
            is_a($kind, ResetPassword::class, true) => config("auth.passwords.{$broker}.expire", 60),
            is_a($kind, VerifyEmail::class, true) => config('auth.verification.expire', 60),
            default => null,
        };

        return $minutes === null ? null : now()->addMinutes((int) $minutes);
    }

    /**
     * An attachment given by its path is read now: the file may be gone by the time the letter is sent. Symfony keeps only
     * the path, and has no other way to replace it.
     */
    private static function readFiles(Email $message): void
    {
        $read = Closure::bind(function (TextPart $part): void {
            if ($part->body instanceof File) {
                $part->body = $part->getBody();
            }
        }, null, TextPart::class);

        foreach ($message->getAttachments() as $part) {
            $read($part);
        }
    }

    private function tell(int $letters): void
    {
        try {
            foreach (UsersWithPermission::query('security.manage')->get() as $user) {
                $locale = $user->preferredLocale();

                Notification::make()
                    ->title((string) __('hata::security.mail.bell.title', locale: $locale))
                    ->body(trans_choice('hata::security.mail.bell.body', $letters, locale: $locale))
                    ->icon('envelope')
                    ->warning()
                    ->sendToDatabase($user);
            }
        } catch (Throwable $exception) {
            Log::warning('The bell could not be told of held letters.', ['exception' => $exception::class]);
        }
    }
}
