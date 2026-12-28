<?php

namespace Hata\Security;

use Hata\Support\Permissions\UsersWithPermission;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Events\Dispatcher;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Email;

/**
 * Listens to every letter Laravel's mailer is about to send, whoever sends it, and holds it while the mail is paused.
 */
final class HoldLetter
{
    /**
     * The letter the other listeners are being asked about.
     */
    private ?Email $asking = null;

    public function __construct(private readonly Dispatcher $events, private readonly MailPause $pause, private readonly HeldMails $letters) {}

    /**
     * Puts it before the listeners there are. The first that returns anything ends the event, and an arrow function
     * always returns something: coming last, this one would not hear of the letter, and the letter would leave.
     */
    public static function listen(Dispatcher $events): void
    {
        $others = (array) ($events->getRawListeners()[MessageSending::class] ?? []);

        $events->forget(MessageSending::class);
        $events->listen(MessageSending::class, [self::class, 'handle']);

        foreach ($others as $listener) {
            $events->listen(MessageSending::class, $listener);
        }
    }

    /**
     * False: the letter is held or cancelled, and is not sent.
     *
     * @throws LetterNotHeld
     */
    public function handle(MessageSending $event): ?bool
    {
        if ($this->asking === $event->message || ! $this->pause->holds() || $this->letsAnAdminIn($event)) {
            return null;
        }

        // the others first: one may change the letter or cancel it
        if ($this->othersCancel($event)) {
            return false;
        }

        $this->letters->hold($event->message, $event->data);

        return false;
    }

    private function othersCancel(MessageSending $event): bool
    {
        $before = $this->asking;
        $this->asking = $event->message;

        try {
            return $this->events->until($event) === false;
        } finally {
            $this->asking = $before;
        }
    }

    /**
     * A new password for a user who may enter the admin: held, it could lock out the one who is to resume the mail. The
     * limits of "Forgot password" have counted it already.
     */
    private function letsAnAdminIn(MessageSending $event): bool
    {
        $to = $event->message->getTo();

        return is_a($event->data['__laravel_notification'] ?? '', ResetPassword::class, true)
            && count($to) === 1
            && UsersWithPermission::query('admin.access')->where('email', $to[0]->getAddress())->exists();
    }
}
