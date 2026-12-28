<?php

use App\Models\User;
use Hata\Channels\ChannelMail;
use Hata\Channels\Deliverer;
use Hata\Channels\DeliveryFailed;
use Hata\Channels\LetterMail;
use Hata\Enums\DeliveryStatus;
use Hata\Hata;
use Hata\Livewire\Admin\Settings\MailSettingsPage;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\HeldMail;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Models\SecurityEvent;
use Hata\Models\Setting;
use Hata\Models\SignUp;
use Hata\Security\HeldMails;
use Hata\Security\HoldLetter;
use Hata\Security\LetterNotHeld;
use Hata\Security\MailPause;
use Hata\Security\SecurityEventType;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Message;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\Fixtures\Inbox\RecordingChannel;

require_once __DIR__.'/../../fixtures/Outbox/helpers.php';

class OrderLetter extends Mailable
{
    public function __construct(private readonly string $path = '') {}

    public function build(): static
    {
        $this->from('shop@example.com', 'Shop')->replyTo('help@example.com', 'Help')->cc('copy@example.com')->bcc('hidden@example.com')
            ->subject('Order 7 is ready')
            ->html('<p>Track it: https://example.com/orders/secret-7</p><img src="cid:logo.png">')
            ->withSymfonyMessage(function (Email $message): void {
                $message->text('Track it: https://example.com/orders/secret-7')->sender('robot@example.com');
                $message->getHeaders()->addTextHeader('X-Order', '7');
                $message->embed('the logo', 'logo.png', 'image/png');
            });

        return $this->path === '' ? $this : $this->attach($this->path, ['as' => 'invoice.pdf', 'mime' => 'application/pdf']);
    }
}

class QueuedLetter extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage)->subject('From the queue')->line('Hello');
    }
}

/**
 * A mail server that does what the test says with each letter.
 */
class SpyTransport extends AbstractTransport
{
    public static ?Closure $onSend = null;

    /** @var list<string> */
    public static array $subjects = [];

    protected function doSend(SentMessage $message): void
    {
        $subject = (string) $message->getOriginalMessage()->getSubject();
        (self::$onSend)?->__invoke($subject);
        self::$subjects[] = $subject;
    }

    public function __toString(): string
    {
        return 'spy';
    }
}

beforeEach(function () {
    SpyTransport::$onSend = null;
    SpyTransport::$subjects = [];
    Mail::extend('spy', fn (): SpyTransport => new SpyTransport);
    config(['mail.mailers.spy' => ['transport' => 'spy'], 'mail.from.address' => 'site@example.com']);
});

function pauseMail(): MailPause
{
    return tap(app(MailPause::class), fn (MailPause $pause) => expect($pause->on(null))->toBeTrue());
}

/**
 * @return list<Email>
 */
function mailed(): array
{
    return Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn (SentMessage $sent): Email => $sent->getOriginalMessage())->all();
}

function releaseMail(): int
{
    return app(HeldMails::class)->release();
}

function mailRaw(string $subject, string $mailer = 'spy'): void
{
    Mail::mailer($mailer)->raw('text', fn (Message $message) => $message->to('olena@example.com')->subject($subject));
}

/**
 * The addresses, names and headers of a letter, and its rendered parts without what differs from one sending to the next.
 */
function letterFacts(Email $letter): array
{
    $names = fn (array $addresses): array => array_map(fn (Address $address): string => $address->toString(), $addresses);

    return [
        $names($letter->getFrom()), $names($letter->getTo()), $names($letter->getCc()), $names($letter->getBcc()), $names($letter->getReplyTo()),
        $letter->getSender()?->toString(), $letter->getSubject(), $letter->getHtmlBody(), $letter->getTextBody(), $letter->getHeaders()->get('X-Order')?->getBody(),
        array_map(fn ($part): array => [$part->getFilename(), $part->getContentType(), $part->getDisposition(), $part->getBody()], $letter->getAttachments()),
        array_map(fn (Address $address): string => $address->getAddress(), Envelope::create($letter)->getRecipients()),
        Envelope::create($letter)->getSender()->getAddress(),
    ];
}

function emailDelivery(array $state = []): ChannelDelivery
{
    $channel = ChannelConnection::factory()->create(['type' => 'email', 'settings' => ['recipients' => ['team@example.com']]]);
    $message = InboxMessage::factory()->for(InboxForm::factory()->create(), 'form')->create();

    return ChannelDelivery::factory()->create(['subject_type' => $message->getMorphClass(), 'subject_id' => $message->id, 'channel_id' => $channel->id, 'type' => 'email', 'next_attempt_at' => now(), ...$state]);
}

describe('the state', function () {
    it('is on once and off once, and each is an event', function () {
        $user = User::factory()->create();
        $pause = app(MailPause::class);

        expect($pause->isOn())->toBeFalse()->and($pause->state())->toBeNull()
            ->and($pause->off($user))->toBeFalse()
            ->and($pause->on($user))->toBeTrue()->and($pause->on($user))->toBeFalse()
            ->and($pause->isOn())->toBeTrue()->and($pause->state()['by'])->toBe($user->id)
            ->and($pause->off($user))->toBeTrue()->and($pause->off($user))->toBeFalse()
            ->and($pause->isOn())->toBeFalse()
            ->and(SecurityEvent::query()->orderBy('id')->pluck('type')->all())->toBe([SecurityEventType::MailPaused, SecurityEventType::MailResumed])
            ->and(SecurityEvent::query()->pluck('user_id')->unique()->all())->toBe([$user->id]);
    });

    it('survives a cleared cache', function () {
        pauseMail();
        Cache::flush();
        app(SiteSettings::class)->apply();

        expect(app(MailPause::class)->isOn())->toBeTrue();
    });

    it('costs a page no query', function () {
        app(MailPause::class)->isOn();
        DB::enableQueryLog();

        expect(app(MailPause::class)->isOn())->toBeFalse()->and(DB::getQueryLog())->toBe([]);
    });

    it('is seen at once by a process that has read the settings before', function () {
        app(SiteSettings::class)->stored();
        // another process writes
        Setting::query()->create(['key' => MailPause::SETTING, 'value' => '{"since":1,"by":null}']);

        mailRaw('Held');

        expect(SpyTransport::$subjects)->toBe([])->and(HeldMail::query()->count())->toBe(1);
    });

    it('does not end what was resumed already: the second choice deletes nothing', function () {
        $pause = pauseMail();
        mailRaw('Stays');
        $pause->off(null);

        expect($pause->off(null, [MailPause::OTHER]))->toBeFalse()->and(HeldMail::query()->count())->toBe(1);
    });
});

describe('a held letter', function () {
    it('arrives whole', function () {
        $path = storage_path('invoice-'.bin2hex(random_bytes(4)));
        File::put($path, "\0\xFFthe invoice");
        Mail::mailer('array')->to('olena@example.com', 'Olena')->send(new OrderLetter($path));
        $pause = pauseMail();
        Mail::mailer('array')->to('olena@example.com', 'Olena')->send(new OrderLetter($path));
        // the file was made for this letter alone
        File::delete($path);

        expect(mailed())->toHaveCount(1);

        $pause->off(null);

        expect(releaseMail())->toBe(1)->and(mailed())->toHaveCount(2)->and(HeldMail::query()->count())->toBe(0);

        [$direct, $released] = mailed();

        expect(letterFacts($released)[10])->toBe([['logo.png', 'image/png', 'inline', 'the logo'], ['invoice.pdf', 'application/pdf', 'attachment', "\0\xFFthe invoice"]])
            ->and($released->toString())->toContain('X-Order: 7');

        // the first letter's file is gone, so it is compared without its attachments
        $facts = letterFacts($released);
        expect($facts[0])->toBe(['"Shop" <shop@example.com>'])->and($facts[1])->toBe(['"Olena" <olena@example.com>'])
            ->and($facts[2])->toBe(['copy@example.com'])->and($facts[3])->toBe(['hidden@example.com'])->and($facts[4])->toBe(['"Help" <help@example.com>'])
            ->and($facts[5])->toBe('robot@example.com')->and($facts[7])->toBe($direct->getHtmlBody())->and($facts[8])->toBe($direct->getTextBody())
            ->and($facts[11])->toEqualCanonicalizing(['olena@example.com', 'copy@example.com', 'hidden@example.com']);
    });

    it('may be a notification, one from the queue, or raw text, and goes through its own mailer', function () {
        $pause = pauseMail();
        $user = User::factory()->create(['email' => 'olena@example.com']);

        $user->notify(new QueuedLetter);
        $user->sendPasswordResetNotification('token');
        mailRaw('Raw');

        expect(mailed())->toBe([])->and($pause->waiting())->toEqual([QueuedLetter::class => 1, ResetPassword::class => 1, MailPause::OTHER => 1]);

        $pause->off(null);
        releaseMail();

        expect(array_map(fn (Email $letter): ?string => $letter->getSubject(), mailed()))->toHaveCount(2)->toContain('From the queue')
            ->and(SpyTransport::$subjects)->toBe(['Raw']);
    });

    it('is stored without an address, a link or a subject in the clear', function () {
        pauseMail();
        Mail::to('olena@example.com')->send(new OrderLetter);

        $row = json_encode(DB::table('held_mails')->first());

        expect($row)->not->toContain('example.com')->not->toContain('secret-7')->not->toContain('Order 7')
            ->and(HeldMail::query()->sole()->recipients)->toBe(['olena@example.com', 'copy@example.com', 'hidden@example.com'])
            ->and(HeldMail::query()->sole()->subject)->toBe('Order 7 is ready');
    });

    it('is not kept when the transaction it was sent in rolls back', function () {
        pauseMail();
        rescue(fn () => DB::transaction(function () {
            mailRaw('Undone');
            throw new RuntimeException;
        }), report: false);

        expect(HeldMail::query()->count())->toBe(0);
    });

    it('is changed or cancelled by the other listeners first, whatever they return', function () {
        pauseMail();
        // an arrow function returns the letter, which ends the event
        Event::listen(MessageSending::class, fn (MessageSending $event) => $event->message->getSubject() === 'Cancel' ? false : $event->message->addBcc('archive@example.com'));

        mailRaw('Cancel');
        mailRaw('Copy');

        expect(SpyTransport::$subjects)->toBe([])
            ->and(HeldMail::query()->sole()->recipients)->toBe(['olena@example.com', 'archive@example.com']);
    });

    it('is held though a listener was there before Hata\'s', function () {
        Event::forget(MessageSending::class);
        Event::listen(MessageSending::class, fn (MessageSending $event) => $event->message->addBcc('archive@example.com'));
        HoldLetter::listen(app('events'));
        pauseMail();

        mailRaw('Copy');

        expect(SpyTransport::$subjects)->toBe([])->and(HeldMail::query()->sole()->recipients)->toBe(['olena@example.com', 'archive@example.com']);
    });

    it('hears nothing of the listeners again when it goes, but for the news that it went', function () {
        $sending = 0;
        $sent = [];
        Event::listen(function (MessageSending $event) use (&$sending) {
            $sending++;
        });
        Event::listen(function (MessageSent $event) use (&$sent) {
            $sent[] = $event->data['mailer'];
        });
        pauseMail()->off(null);
        app(MailPause::class)->on(null);
        mailRaw('Once');
        app(MailPause::class)->off(null);
        releaseMail();

        expect(SpyTransport::$subjects)->toBe(['Once'])->and($sending)->toBe(1)->and($sent)->toBe(['spy']);
    });

    it('that cannot be stored is an exception that says nothing of it', function (Closure $break) {
        pauseMail();
        Log::spy();
        $break();

        try {
            mailRaw('The secret subject');
            $this->fail('It was swallowed.');
        } catch (LetterNotHeld $exception) {
            expect($exception->getMessage())->not->toContain('secret')->and($exception->getPrevious())->toBeNull();
        }

        expect(SpyTransport::$subjects)->toBe([]);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $text, array $context): bool => ! str_contains(json_encode([$text, $context]), 'secret') && ! str_contains(json_encode($context), 'olena@'))->once();
    })->with([
        'a row the database refuses' => [fn () => HeldMail::creating(fn () => throw new RuntimeException('secret'))],
        'a mailer nobody can find again' => [function () {
            Mail::mailer('spy');
            config(['mail.mailers.spy' => null]);
        }],
    ]);
});

describe('the letters that still go', function () {
    it('are a password reset for who may enter the admin, and not one for a buyer', function () {
        seedRolesAndPermissions();
        pauseMail();
        User::factory()->withRole('editor')->create(['email' => 'editor@example.com'])->sendPasswordResetNotification('token');
        User::factory()->create(['email' => 'buyer@example.com'])->sendPasswordResetNotification('token');

        expect(array_map(fn (Email $letter): string => $letter->getTo()[0]->getAddress(), mailed()))->toBe(['editor@example.com'])
            ->and(HeldMail::query()->sole()->recipients)->toBe(['buyer@example.com']);
    });

    it('do not include another letter to the same admin', function () {
        seedRolesAndPermissions();
        pauseMail();
        User::factory()->withRole('editor')->create()->notify(new QueuedLetter);

        expect(mailed())->toBe([]);
    });

    it('are the test letter of the Email settings', function () {
        seedRolesAndPermissions();
        pauseMail();
        $this->actingAs(User::factory()->withRole('super-admin')->create(['email' => 'owner@example.com']));

        Livewire::test(MailSettingsPage::class)->call('sendTestEmail');
        mailRaw('Held');

        expect(mailed())->toHaveCount(1)->and(HeldMail::query()->count())->toBe(1);
    });
});

describe('the release', function () {
    it('sends nothing while the mail is paused', function () {
        pauseMail();
        mailRaw('Waits');

        expect(releaseMail())->toBe(0)->and(SpyTransport::$subjects)->toBe([])->and(HeldMail::query()->sole()->attempts)->toBe(0);
    });

    it('sends as many a minute as it is told, the oldest first', function () {
        config(['hata.security.mails_per_minute' => 2]);
        $pause = pauseMail();
        array_map(mailRaw(...), ['1', '2', '3']);
        $pause->off(null);

        expect(releaseMail())->toBe(2)->and(SpyTransport::$subjects)->toBe(['1', '2'])
            ->and(releaseMail())->toBe(1)->and(SpyTransport::$subjects)->toBe(['1', '2', '3']);
    });

    it('sends each letter once when two of them run', function () {
        $pause = pauseMail();
        array_map(mailRaw(...), ['1', '2', '3']);
        $pause->off(null);
        // the second starts while the first is sending
        SpyTransport::$onSend = function () {
            SpyTransport::$onSend = null;
            expect(releaseMail())->toBe(2);
        };

        expect(releaseMail())->toBe(1)->and(SpyTransport::$subjects)->toEqualCanonicalizing(['1', '2', '3'])->and(HeldMail::query()->count())->toBe(0);
    });

    it('leaves a letter another process has claimed meanwhile', function () {
        $pause = pauseMail();
        array_map(mailRaw(...), ['1', '2']);
        $pause->off(null);
        SpyTransport::$onSend = fn () => HeldMail::query()->whereNull('claimed_at')->update(['claimed_at' => now()]);

        expect(releaseMail())->toBe(1)->and(SpyTransport::$subjects)->toBe(['1'])->and(HeldMail::query()->count())->toBe(1);
    });

    it('stops when the mail is paused again', function () {
        $pause = pauseMail();
        array_map(mailRaw(...), ['1', '2', '3']);
        $pause->off(null);
        SpyTransport::$onSend = fn () => $pause->on(null);

        expect(releaseMail())->toBe(1)->and(SpyTransport::$subjects)->toBe(['1'])->and($pause->waiting())->toBe([MailPause::OTHER => 2]);
    });

    it('tries a failed letter a few times, then keeps it as failed', function () {
        $pause = pauseMail();
        mailRaw('Refused');
        $pause->off(null);
        SpyTransport::$onSend = fn () => throw new TransportException('the secret host', 550);
        Log::spy();

        foreach ([...HeldMails::RETRY_MINUTES, 1000] as $attempt => $minutes) {
            releaseMail();
            releaseMail();
            expect(HeldMail::query()->sole()->attempts)->toBe($attempt + 1);
            $this->travel($minutes)->minutes();
        }

        releaseMail();
        $letter = HeldMail::query()->sole();

        expect($letter->attempts)->toBe(6)->and($letter->failed_at)->not->toBeNull()->and($letter->errorText())->toContain('550')
            ->and($pause->waiting())->toBe([])->and($pause->failed())->toBe([MailPause::OTHER => 1]);
        Log::shouldNotHaveReceived('warning', fn (string $text, array $context): bool => str_contains(json_encode($context), 'secret'));
    });

    it('never sends again a letter whose process was killed, and says so', function () {
        $pause = pauseMail();
        mailRaw('Maybe sent');
        $pause->off(null);
        HeldMail::query()->update(['claimed_at' => now(), 'attempts' => 1]);
        releaseMail();
        expect(HeldMail::query()->sole()->failed_at)->toBeNull();

        $this->travel(10)->minutes();
        releaseMail();
        releaseMail();

        expect(SpyTransport::$subjects)->toBe([])->and(HeldMail::query()->sole()->errorText())->toBe(__('hata::security.mail.interrupted'))
            ->and($pause->failed())->toBe([MailPause::OTHER => 1]);
    });

    it('keeps a letter it cannot read as failed, and sends the rest', function () {
        $pause = pauseMail();
        array_map(mailRaw(...), ['1', '2']);
        $pause->off(null);
        DB::table('held_mails')->orderBy('id')->limit(1)->update(['message' => 'under another key']);

        expect(releaseMail())->toBe(1)->and(SpyTransport::$subjects)->toBe(['2'])
            ->and(HeldMail::query()->sole()->errorText())->toBe(__('hata::security.mail.unreadable'));
    });

    it('does not send a link that is dead by then', function () {
        config(['auth.passwords.users.expire' => 30, 'auth.verification.expire' => 90]);
        $pause = pauseMail();
        $user = User::factory()->unverified()->create();
        $user->sendPasswordResetNotification('token');
        $user->notify(new VerifyEmail);

        $this->travel(31)->minutes();
        expect($pause->waiting())->toBe([VerifyEmail::class => 1]);
        $pause->off(null);
        releaseMail();

        expect(mailed())->toHaveCount(1)->and(mailed()[0]->getHtmlBody())->toContain('verify')->and(HeldMail::query()->count())->toBe(0);
    });

    it('sends the rest when some kinds are deleted', function () {
        $pause = pauseMail();
        User::factory()->create()->sendPasswordResetNotification('token');
        mailRaw('Order');

        expect($pause->off(null, [ResetPassword::class]))->toBeTrue()->and(releaseMail())->toBe(1)
            ->and(mailed())->toBe([])->and(SpyTransport::$subjects)->toBe(['Order'])
            ->and(SecurityEvent::query()->where('type', SecurityEventType::MailResumed)->sole()->data)->toBe(['deleted' => 1]);
    });
});

describe('the deliveries', function () {
    it('of the email channel wait without an attempt, and go when the mail is resumed', function () {
        $pause = pauseMail();
        $delivery = emailDelivery();

        expect(deliverDue())->toBe(0);
        $delivery->refresh();
        expect($delivery->status)->toBe(DeliveryStatus::Pending)->and($delivery->attempts)->toBe(0)->and($delivery->next_attempt_at)->toBeNull()
            ->and($delivery->errorText())->toBe(__('hata::inbox.errors.mail_paused'))
            ->and(view('hata::partials.admin.inbox.delivery-status-cell', ['record' => $delivery])->render())->toContain(__('hata::inbox.errors.mail_paused'))->not->toContain('next attempt')
            ->and($pause->waiting())->toBe([ChannelMail::class => 1])->and(HeldMail::query()->count())->toBe(0);

        $this->travel(3)->days();
        app(Deliverer::class)->again($delivery);
        expect($delivery->refresh()->attempts)->toBe(0)->and($delivery->next_attempt_at)->toBeNull();

        $pause->off(null);
        releaseMail();

        expect(deliverDue())->toBe(1)->and(mailed())->toHaveCount(1)->and($delivery->refresh()->status)->toBe(DeliveryStatus::Sent)->and($delivery->error)->toBeNull();
    });

    it('of a kind that is deleted fail, and may be sent again by hand', function () {
        $pause = pauseMail();
        $form = emailDelivery();
        deliverDue();
        $outgoing = emailDelivery(['outgoing' => 'shop.order', 'next_attempt_at' => null, 'error' => ChannelDelivery::MAIL_PAUSED]);

        expect($pause->waiting())->toEqual([ChannelMail::class => 1, LetterMail::class => 1]);
        $pause->off(null, [ChannelMail::class]);

        expect($form->refresh()->status)->toBe(DeliveryStatus::Failed)->and($form->errorText())->toBe(__('hata::inbox.errors.mail_dropped'))
            ->and($outgoing->refresh()->status)->toBe(DeliveryStatus::Pending);

        app(Deliverer::class)->again($form);
        expect($form->refresh()->status)->toBe(DeliveryStatus::Sent);
    });

    it('of the other channels go on', function () {
        RecordingChannel::reset();
        Hata::channels()->add(RecordingChannel::class);
        pauseMail();
        $channel = ChannelConnection::factory()->create(['type' => 'recording']);
        $delivery = emailDelivery(['type' => 'recording', 'channel_id' => $channel->id]);

        expect(deliverDue())->toBe(1)->and($delivery->refresh()->status)->toBe(DeliveryStatus::Sent);
    });

    it('a test of the email channel says that the mail is paused', function () {
        pauseMail();
        $channel = emailDelivery()->channel;

        expect(fn () => app(Deliverer::class)->test($channel))->toThrow(DeliveryFailed::class, ChannelDelivery::MAIL_PAUSED)
            ->and(HeldMail::query()->count())->toBe(0);
    });
});

describe('the commands', function () {
    it('pause, resume and release', function () {
        $this->artisan('hata:mail-pause')->assertSuccessful();
        User::factory()->create()->sendPasswordResetNotification('token');
        mailRaw('Order');

        $this->artisan('hata:mail-resume', ['--drop' => ['Nonsense']])->assertFailed();
        expect(app(MailPause::class)->isOn())->toBeTrue()->and(HeldMail::query()->count())->toBe(2);

        $this->artisan('hata:mail-resume', ['--drop' => ['ResetPassword']])->assertSuccessful();
        $this->artisan('hata:mail-resume')->expectsOutputToContain('not paused')->assertSuccessful();
        $this->artisan('hata:mail-release')->expectsOutputToContain('Sent 1 held letter(s).')->assertSuccessful();
        expect(SpyTransport::$subjects)->toBe(['Order']);
    });

    it('delete letters after 14 days, and tell the bell once, the day before', function () {
        seedRolesAndPermissions();
        $owner = User::factory()->withRole('super-admin')->create();
        $editor = User::factory()->withRole('editor')->create();
        pauseMail();
        mailRaw('Old');

        foreach ([12 => [1, 0], 13 => [1, 1], 14 => [0, 1]] as $day => [$letters, $notices]) {
            $this->travelTo(HeldMail::query()->first()->created_at->copy()->addDays($day));
            $this->artisan('hata:security-prune')->assertSuccessful();
            expect(HeldMail::query()->count())->toBe($letters)->and($owner->notifications()->count())->toBe($notices);
        }

        expect($editor->notifications()->count())->toBe(0);
    });
});

it('names every kind in both languages', function (string $kind) {
    foreach (['en', 'uk'] as $locale) {
        app()->setLocale($locale);
        expect(MailPause::label($kind))->not->toStartWith('hata::')->not->toBe(class_basename($kind));
    }
})->with([VerifyEmail::class, ResetPassword::class, ChannelMail::class, LetterMail::class, MailPause::OTHER]);

it('calls a letter it does not know by its class', function () {
    expect(MailPause::label(OrderLetter::class))->toBe('OrderLetter');
});

it('tells a person that the letter asked for again could not be sent', function () {
    config(['hata.panel.registration_confirms_email' => true]);
    $user = User::factory()->unverified()->create();
    SignUp::record($user, '203.0.113.7');
    config(['mail.default' => 'spy']);
    SpyTransport::$onSend = fn () => throw new TransportException('the secret host');
    $this->actingAs($user)->from(route('verification.notice'));

    $this->post(route('verification.send'))->assertRedirect(route('verification.notice'))->assertSessionHasErrors(['email' => __('hata::auth.verify_email.not_sent')]);
    $this->postJson(route('verification.send'))->assertStatus(503)->assertJsonValidationErrors('email');
});

it('goes on without its table, on a site that is not migrated yet', function () {
    Log::spy();
    $before = HeldMail::query()->toBase()->from;
    DB::connection()->beforeExecuting(function (string $query) use ($before): void {
        if (str_contains($query, $before)) {
            throw new QueryException('test', $query, [], new PDOException('the secret of the store'));
        }
    });

    $this->artisan('hata:mail-release')->assertSuccessful();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $text, array $context): bool => ! str_contains($text.json_encode($context), 'secret'));
});

it('holds and sends a letter of a failover mailer through the whole of it', function () {
    Mail::extend('broken', fn (): AbstractTransport => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('down');
        }

        public function __toString(): string
        {
            return 'broken';
        }
    });
    config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.mailers.both' => ['transport' => 'failover', 'mailers' => ['broken', 'spy'], 'retry_after' => 60]]);
    $pause = pauseMail();

    mailRaw('One', 'both');
    expect(SpyTransport::$subjects)->toBe([])->and(HeldMail::query()->sole()->mailer)->toBe('both');

    $pause->off(null);
    expect(releaseMail())->toBe(1)->and(SpyTransport::$subjects)->toBe(['One'])->and(HeldMail::query()->count())->toBe(0);
});
