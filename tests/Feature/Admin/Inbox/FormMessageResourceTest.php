<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Hata\Enums\DeliveryStatus;
use Hata\Enums\MessageStatus;
use Hata\Hata;
use Hata\Inbox\Messages;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Resources\RelationManagers\DeliveriesRelationManager;
use Hata\Testing\AssertsListQueries;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Inbox\RecordingChannel;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    RecordingChannel::reset();
    Hata::channels()->add(RecordingChannel::class);
});

/**
 * @param  list<string>  $abilities  of `form-messages`
 */
function inboxReader(array $abilities = ['view', 'edit', 'delete']): User
{
    $user = User::factory()->withPermissions(['admin.access', ...array_map(fn (string $ability): string => "form-messages.{$ability}", $abilities)])->create();
    test()->actingAs($user);

    return $user;
}

function messagesList(): Testable
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'form-messages']);
}

function messagePage(InboxMessage $message): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'form-messages', 'record' => $message->id]);
}

function deliveriesOf(InboxMessage $message): Testable
{
    return Livewire::test(DeliveriesRelationManager::class, ['ownerResource' => 'form-messages', 'ownerKey' => $message->id]);
}

function inboxMessage(array $data = ['name' => 'Olena'], MessageStatus $status = MessageStatus::New, ?InboxForm $form = null): InboxMessage
{
    return InboxMessage::factory()->for($form ?? InboxForm::factory()->create(), 'form')->status($status)->create(['data' => $data]);
}

/**
 * @return list<string>
 */
function shownSenders(Testable $list): array
{
    return array_values(collect($list->instance()->records->items())->map(fn (InboxMessage $message): string => (string) $message->senderName())->sort()->all());
}

/**
 * @return list<string>
 */
function menuBadges(string $html): array
{
    preg_match_all('~<[a-z]+[^>]*\sdata-flux-navlist-badge(?:="[^"]*")?[^>]*>(.*?)</~s', $html, $badges);

    return array_values(array_map(fn (string $badge): string => trim(strip_tags($badge)), $badges[1]));
}

describe('permissions', function () {
    it('needs form-messages.view for the list and a message', function () {
        $message = inboxMessage();
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'forms.view', 'forms.edit'])->create());

        $this->get('/admin/form-messages')->assertForbidden();
        $this->get("/admin/form-messages/{$message->id}/edit")->assertForbidden();
        expect($message->refresh()->status)->toBe(MessageStatus::New);
    });

    it('opens the messages and nothing of the forms with it alone', function () {
        $message = inboxMessage();
        inboxReader(['view']);

        $this->get('/admin/form-messages')->assertOk()->assertSee('Olena');
        $this->get("/admin/form-messages/{$message->id}/edit")->assertOk()->assertSee('Olena');
        $this->get('/admin/forms')->assertForbidden();
        $this->get("/admin/forms/{$message->form_id}/edit")->assertForbidden();
    });

    it('is the admin\'s by default and not the editor\'s', function () {
        $this->actingAs(User::factory()->withRole('editor')->create())->get('/admin/form-messages')->assertForbidden();
        $this->actingAs(User::factory()->withRole('admin')->create())->get('/admin/form-messages')->assertOk();
    });

    it('lets nobody write a message', function () {
        $this->actingAs(User::factory()->withRole('super-admin')->create());

        $this->get('/admin/form-messages/create')->assertForbidden();
        messagesList()->assertActionHidden('create', placement: 'header');
    });

    it('refuses a forged action without its permission', function (string $action, array $abilities, MessageStatus $status) {
        $message = inboxMessage(status: $status);
        inboxReader($abilities);

        messagesList()->set('activeTab', $status === MessageStatus::Spam ? 'spam' : 'new')->mountAction($action, record: $message)->assertForbidden();
        messagePage($message)->mountAction($action, placement: 'header')->assertForbidden();
        // who may edit has read it by opening it
        expect($message->refresh()->status)->toBe($action === 'delete' ? MessageStatus::Read : $status);
    })->with([
        ['archive', ['view', 'delete'], MessageStatus::New],
        ['spam', ['view', 'delete'], MessageStatus::New],
        ['notSpam', ['view', 'delete'], MessageStatus::Spam],
        ['delete', ['view', 'edit'], MessageStatus::New],
    ]);

    it('refuses a forged bulk action without its permission', function (string $action, array $abilities) {
        $message = inboxMessage();
        inboxReader($abilities);

        messagesList()->mountAction($action, records: [$message->id])->assertForbidden();
        expect($message->refresh()->status)->toBe(MessageStatus::New);
    })->with([['markRead', ['view', 'delete']], ['archive', ['view', 'delete']], ['delete', ['view', 'edit']]]);

    it('refuses the note and "Send again" without edit', function () {
        $message = inboxMessage();
        $delivery = ChannelDelivery::factory()->for($message, 'subject')->create(['status' => DeliveryStatus::Failed]);
        inboxReader(['view']);

        messagePage($message)->set('data.note', 'mine')->call('save')->assertForbidden();
        deliveriesOf($message)->mountAction('sendAgain', record: $delivery)->assertForbidden();
        expect($message->refresh()->note)->toBeNull()->and($delivery->refresh()->status)->toBe(DeliveryStatus::Failed);
    });
});

describe('the list', function () {
    it('holds in each tab what it says, new first', function () {
        foreach (MessageStatus::cases() as $status) {
            inboxMessage(['name' => $status->value], $status);
        }
        inboxReader();
        $list = messagesList();

        expect(shownSenders($list))->toBe(['new'])
            ->and(shownSenders($list->set('activeTab', 'all')))->toBe(['new', 'read'])
            ->and(shownSenders($list->set('activeTab', 'archive')))->toBe(['archived'])
            ->and(shownSenders($list->set('activeTab', 'spam')))->toBe(['spam'])
            ->and($list->instance()->counts)->toBe(['new' => 1, 'all' => 2, 'archive' => 1, 'spam' => 1]);
    });

    it('narrows to one form', function () {
        $contact = InboxForm::factory()->create(['name' => 'Contact']);
        inboxMessage(['name' => 'Olena'], form: $contact);
        inboxMessage(['name' => 'Petro']);
        inboxReader();

        expect(shownSenders(messagesList()->set('filters.form', (string) $contact->id)))->toBe(['Olena']);
        $this->get("/admin/form-messages?filter[form]={$contact->id}")->assertOk()->assertSee('Olena')->assertDontSee('Petro');
    });

    it('searches the text whatever its letter case, Cyrillic too', function () {
        inboxMessage(['name' => 'Оля', 'message' => 'Скільки коштує?']);
        inboxMessage(['name' => 'Petro']);
        inboxReader();

        expect(shownSenders(messagesList()->set('search', 'оля')))->toBe(['Оля'])
            ->and(shownSenders(messagesList()->set('search', 'КОШТУЄ')))->toBe(['Оля']);
    });

    it('shows 25 a page with a fixed number of queries', function () {
        inboxReader();
        $form = InboxForm::factory()->create();

        $this->assertListQueriesStable(function (int $count) use ($form): void {
            InboxMessage::factory()->count($count)->for($form, 'form')->create();
            // the menu's count, which a change clears
            app(Messages::class)->newCount();
        }, fn () => $this->get('/admin/form-messages')->assertOk());

        InboxMessage::factory()->count(10)->for($form, 'form')->create();
        expect(messagesList()->instance()->records->count())->toBe(25);
    });

    it('shows who, the contact, the form and the number, a new one marked', function () {
        $form = InboxForm::factory()->create(['name' => 'Contact form']);
        $message = inboxMessage(['topic' => '', 'name' => 'Olena', 'phone' => '+380 44 123-45-67'], form: $form);
        inboxReader();

        messagesList()->assertSee(['Olena', '+380 44 123-45-67', 'Contact form', '#'.$message->number])->assertSeeHtml('data-test="message-new-'.$message->id.'"');
        $message->update(['status' => MessageStatus::Read]);
        messagesList()->set('activeTab', 'all')->assertSee('Olena')->assertDontSeeHtml('data-test="message-new-'.$message->id.'"');
    });

    it('marks, archives and deletes many at once', function () {
        [$one, $two, $three] = [inboxMessage(), inboxMessage(), inboxMessage()];
        $spam = inboxMessage(status: MessageStatus::Spam);
        inboxReader();

        messagesList()->callAction('markRead', records: [$one->id, $spam->id])->assertHasNoErrors();
        expect($one->refresh()->status)->toBe(MessageStatus::Read)->and($one->read_at)->not->toBeNull()
            ->and($spam->refresh()->status)->toBe(MessageStatus::Spam);

        messagesList()->callAction('archive', records: [$two->id]);
        expect($two->refresh()->status)->toBe(MessageStatus::Archived);

        messagesList()->callAction('delete', records: [$three->id]);
        expect($three->fresh())->toBeNull();
    });

    it('invites to the forms while there is no message', function () {
        inboxReader();

        messagesList()->assertSee(__('hata::inbox.messages.empty.heading'));
    });
});

describe('a message', function () {
    it('becomes read when it opens, once', function () {
        $this->freezeSecond();
        $message = inboxMessage();
        inboxReader();

        $this->get("/admin/form-messages/{$message->id}/edit")->assertOk();
        expect($message->refresh()->status)->toBe(MessageStatus::Read)->and($message->read_at?->equalTo(now()))->toBeTrue();

        $this->travel(5)->minutes();
        messagePage($message)->call('$refresh');
        expect($message->refresh()->read_at?->equalTo(now()->subMinutes(5)))->toBeTrue();
    });

    it('leaves an archived one and a spam one as they are', function (MessageStatus $status) {
        $message = inboxMessage(status: $status);
        inboxReader();
        messagePage($message);

        expect($message->refresh()->status)->toBe($status)->and($message->read_at)->toBeNull();
    })->with([MessageStatus::Archived, MessageStatus::Spam]);

    it('stays new when who opens it may only look', function () {
        $message = inboxMessage();
        inboxReader(['view']);
        messagePage($message)->assertSee('Olena');

        expect($message->refresh()->status)->toBe(MessageStatus::New);
    });

    it('is a 404 when it is deleted, also under an open page', function () {
        $message = inboxMessage();
        inboxReader();
        $page = messagePage($message);
        $message->delete();

        $this->get("/admin/form-messages/{$message->id}/edit")->assertNotFound();
        $page->call('save')->assertNotFound();
    });

    it('shows what was typed as text everywhere', function () {
        $script = '<script>alert(1)</script>';
        $form = InboxForm::factory()->create(['name' => $script]);
        $message = InboxMessage::factory()->for($form, 'form')->create(['data' => [$script => $script, 'groups' => ['a', '<b>b</b>']], 'user_agent' => $script, 'page_url' => 'https://example.com/?q='.$script]);
        inboxReader();

        $this->get('/admin/form-messages')->assertOk()->assertSee($script)->assertDontSee($script, false);
        $this->get("/admin/form-messages/{$message->id}/edit")->assertOk()->assertSee($script)->assertSee('a, <b>b</b>')->assertDontSee($script, false)->assertDontSee('<b>b</b>', false);
        messagePage($message)->mountAction('delete', placement: 'header')->assertDontSeeHtml($script);
    });

    it('links only a real address, phone and web page', function () {
        $message = InboxMessage::factory()->create([
            'data' => [
                'email' => 'olena@example.com',
                'phone' => '+380 (44) 123-45-67',
                'site' => 'https://example.com/a?b=1',
                'bad' => 'javascript:alert(1)',
                'data' => 'data:text/html,x',
                'year' => '2026',
                'text' => "first line\nsecond line",
            ],
            'page_url' => 'https://shop.example/contact',
        ]);
        inboxReader();

        $html = messagePage($message)->html();
        preg_match_all('/<dd.*?<\/dd>/s', $html, $cells);
        preg_match_all('/href="([^"]*)"/', implode('', $cells[0]), $links);

        expect($links[1])->toBe(['mailto:olena@example.com', 'tel:+380441234567', 'https://example.com/a?b=1', 'https://shop.example/contact'])
            ->and($html)->toContain('whitespace-pre-line');
    });

    it('answers by mail only to an address, whose own signs add nothing to the letter', function () {
        inboxReader();
        $with = inboxMessage(['name' => 'a', 'email' => 'x?bcc=y@example.com']);

        messagePage($with)->assertActionVisible('reply', placement: 'header')->assertSeeHtml('mailto:x%3Fbcc%3Dy@example.com')->assertDontSeeHtml('mailto:x?bcc');
        messagePage(inboxMessage(['name' => 'a']))->assertActionHidden('reply', placement: 'header');
    });

    it('shows the message as JSON too, in the order it was sent', function () {
        $message = inboxMessage(['name' => 'Олена', 'days' => ['Mon', 'Wed'], 'url' => 'https://example.com/<b>']);
        inboxReader();

        messagePage($message)->assertSeeHtml('data-test="form-tab-json"')
            ->assertSee("{\n    \"name\": \"Олена\",\n    \"days\": [\n        \"Mon\",\n        \"Wed\"\n    ],\n    \"url\": \"https://example.com/<b>\"\n}");
    });

    it('keeps the note', function () {
        $message = inboxMessage();
        inboxReader();

        messagePage($message)->assertDontSee('hata_resources.')->set('data.note', 'Call on Monday')->call('save')->assertHasNoErrors();
        expect($message->refresh()->note)->toBe('Call on Monday')->and($message->data)->toBe(['name' => 'Olena']);
    });

    it('goes to the archive and back, and to spam', function () {
        $message = inboxMessage();
        inboxReader();
        $page = messagePage($message);

        $page->callAction('archive', placement: 'header');
        expect($message->refresh()->status)->toBe(MessageStatus::Archived);
        $page->callAction('unarchive', placement: 'header');
        expect($message->refresh()->status)->toBe(MessageStatus::Read);
        $page->callAction('spam', placement: 'header');
        expect($message->refresh()->status)->toBe(MessageStatus::Spam);
        $page->assertActionHidden('archive', placement: 'header')->assertActionVisible('notSpam', placement: 'header');
    });

    it('"Not spam" makes it new and its deliveries once', function () {
        Queue::fake();
        $form = InboxForm::factory()->create();
        ChannelConnection::factory()->usedBy($form)->create(['type' => 'recording', 'settings' => ['room' => 'one']]);
        $message = inboxMessage(status: MessageStatus::Spam, form: $form);
        inboxReader();

        messagesList()->set('activeTab', 'spam')->callAction('notSpam', record: $message);
        expect($message->refresh()->status)->toBe(MessageStatus::New)->and($message->deliveries()->count())->toBe(1);

        $message->update(['status' => MessageStatus::Spam]);
        messagePage($message)->callAction('notSpam', placement: 'header');
        expect($message->refresh()->status)->toBe(MessageStatus::New)->and($message->deliveries()->count())->toBe(1);
    });
});

describe('deliveries', function () {
    it('shows where they went and why one failed, and nothing else of the channel', function () {
        $form = InboxForm::factory()->create();
        $channel = ChannelConnection::factory()->usedBy($form)->create(['type' => 'webhook', 'settings' => ['url' => 'https://example.com/hidden-path', 'authorization' => 'bearer', 'token' => 'top-secret']]);
        $message = inboxMessage(form: $form);
        ChannelDelivery::factory()->for($message, 'subject')->create(['channel_id' => $channel->id, 'type' => 'webhook', 'target' => 'https://example.com/…', 'status' => DeliveryStatus::Failed, 'attempts' => 6, 'response_code' => 500, 'error' => 'hata::inbox.errors.http']);
        inboxReader();

        deliveriesOf($message)
            ->assertSee(['Webhook', 'https://example.com/…', __('hata::inbox.delivery_status.failed'), __('hata::inbox.errors.http', ['code' => 500])])
            ->assertDontSee('top-secret')->assertDontSee('hidden-path');
    });

    it('follows "Not spam" without a reload, and says why there were none', function () {
        $form = InboxForm::factory()->create();
        ChannelConnection::factory()->usedBy($form)->create(['name' => 'Managers', 'type' => 'recording', 'settings' => ['room' => 'one']]);
        $message = inboxMessage(status: MessageStatus::Spam, form: $form);
        inboxReader();

        $deliveries = deliveriesOf($message)->assertSee(__('hata::inbox.deliveries.empty.spam'));
        messagePage($message)->callAction('notSpam', placement: 'header')->assertDispatched('hata-relations-refresh');
        $deliveries->dispatch('hata-relations-refresh')->assertSee(['Managers', 'room one']);

        // the row tells what it was when the channel is gone
        ChannelConnection::query()->delete();
        deliveriesOf($message)->assertSee('Managers');
        deliveriesOf(inboxMessage(form: $form))->assertSee(__('hata::inbox.deliveries.empty.text'));
    });

    it('shows the times on a site whose dates are immutable', function () {
        inboxReader();
        Date::use(CarbonImmutable::class);
        $message = inboxMessage();
        ChannelDelivery::factory()->for($message, 'subject')->create(['status' => DeliveryStatus::Sent, 'sent_at' => now()]);
        ChannelDelivery::factory()->for($message, 'subject')->create(['attempts' => 1, 'error' => 'x', 'next_attempt_at' => now()->addMinute()]);

        deliveriesOf($message)->assertOk()->assertSee(DeliveryStatus::Sent->label());
        messagePage($message)->assertOk();
    })->after(fn () => Date::useDefault());

    it('sends a failed one again', function () {
        $form = InboxForm::factory()->create();
        $channel = ChannelConnection::factory()->usedBy($form)->create(['type' => 'recording', 'settings' => ['room' => 'one']]);
        $message = inboxMessage(form: $form);
        $failed = ChannelDelivery::factory()->for($message, 'subject')->create(['channel_id' => $channel->id, 'type' => 'recording', 'status' => DeliveryStatus::Failed, 'attempts' => 6, 'error' => 'x']);
        $sent = ChannelDelivery::factory()->for($message, 'subject')->create(['channel_id' => $channel->id, 'type' => 'recording', 'status' => DeliveryStatus::Sent]);
        inboxReader();

        deliveriesOf($message)->assertActionHidden('sendAgain', record: $sent)->callAction('sendAgain', record: $failed);
        expect($failed->refresh()->status)->toBe(DeliveryStatus::Sent)->and($failed->attempts)->toBe(1)->and(RecordingChannel::$sent)->toHaveCount(1);
    });

    it('offers to send one that nobody took, not one being sent', function () {
        $message = inboxMessage();
        $left = ChannelDelivery::factory()->for($message, 'subject')->create(['next_attempt_at' => now()->subSecond()]);
        $sending = ChannelDelivery::factory()->for($message, 'subject')->create(['attempts' => 1, 'next_attempt_at' => now()->addMinute()]);
        inboxReader();

        deliveriesOf($message)->assertActionVisible('sendAgain', record: $left)->assertActionHidden('sendAgain', record: $sending);
    });
});

describe('the bell', function () {
    it('reaches everyone who may view messages, without the visitor\'s words', function () {
        $reader = inboxReader(['view']);
        auth()->logout();
        $super = User::factory()->withRole('super-admin')->create();
        $admin = User::factory()->withRole('admin')->create();
        User::factory()->withRole('editor')->create();
        $form = InboxForm::factory()->create(['name' => 'Contact']);

        $this->postJson("/f/{$form->code}", ['name' => 'Secret Olena'])->assertOk();

        $rows = DatabaseNotification::query()->get();
        expect($rows->pluck('notifiable_id')->sort()->values()->all())->toBe(collect([$reader->id, $super->id, $admin->id])->sort()->values()->all())
            ->and(json_encode($rows->first()->data))->toContain('Contact')->toContain('form-messages')->not->toContain('Olena');
    });

    it('is silent for spam and for a form that does not notify', function (array $form, array $data) {
        User::factory()->withRole('admin')->create();
        $this->postJson('/f/'.InboxForm::factory()->create($form)->code, ['name' => 'a', ...$data])->assertOk();

        expect(DatabaseNotification::query()->count())->toBe(0);
    })->with([[[], ['_gotcha' => 'x']], [['notifies' => false], []]]);

    it('comes after the answer, and its failure costs nothing and says nothing of the message', function () {
        User::factory()->withRole('admin')->create();
        $form = InboxForm::factory()->create();
        // refused before the database sees it: a failed query would end the test's own transaction on PostgreSQL
        DB::connection()->beforeExecuting(function (string $query): void {
            throw_if(preg_match('/^insert into .notifications/', $query) === 1, new RuntimeException('down'));
        });
        $logged = [];
        Event::listen(function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.json_encode($event->context);
        });

        $this->postJson("/f/{$form->code}", ['name' => 'Olena'])->assertOk()->assertJson(['ok' => true]);

        expect(InboxMessage::query()->count())->toBe(1)->and($logged)->toHaveCount(1)->and($logged[0])->not->toContain('Olena');
    });
});

describe('the badge', function () {
    it('counts the new ones with no query while cached', function () {
        inboxMessage();
        inboxMessage();
        inboxMessage(status: MessageStatus::Read);

        expect(app(Messages::class)->newCount())->toBe(2);

        app()->forgetScopedInstances();
        DB::enableQueryLog();
        DB::flushQueryLog();
        expect(app(Messages::class)->newCount())->toBe(2)->and(DB::getQueryLog())->toBe([]);
        DB::disableQueryLog();
    });

    it('is right after every change', function (Closure $change, int $left) {
        inboxReader();
        $form = InboxForm::factory()->create();
        $messages = InboxMessage::factory()->count(2)->for($form, 'form')->create();
        expect(app(Messages::class)->newCount())->toBe(2);

        $change($messages[0], $form);

        expect(app(Messages::class)->newCount())->toBe($left);
    })->with([
        'opened' => [fn (InboxMessage $message) => messagePage($message), 1],
        'archived' => [fn (InboxMessage $message) => messagesList()->callAction('archive', record: $message), 1],
        'spam' => [fn (InboxMessage $message) => messagesList()->callAction('spam', record: $message), 1],
        'deleted' => [fn (InboxMessage $message) => messagesList()->callAction('delete', record: $message), 1],
        'many read' => [fn (InboxMessage $message, InboxForm $form) => messagesList()->callAction('markRead', records: $form->messages()->pluck('id')->all()), 0],
        'the form deleted' => [fn (InboxMessage $message, InboxForm $form) => $form->delete(), 0],
        'a new one received' => [fn (InboxMessage $message, InboxForm $form) => test()->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk(), 3],
        'not spam' => [function (InboxMessage $message, InboxForm $form) {
            messagesList()->set('activeTab', 'spam')->callAction('notSpam', record: inboxMessage(status: MessageStatus::Spam, form: $form));
        }, 3],
    ]);

    it('stands in the menu for who may view messages', function () {
        inboxMessage();
        inboxReader(['view']);
        expect(menuBadges($this->get('/admin')->assertOk()->getContent()))->toBe(['1']);

        $this->actingAs(User::factory()->withPermissions(['admin.access', 'forms.view'])->create());
        $html = $this->get('/admin')->assertOk()->assertSee('/admin/forms', false)->assertDontSee('/admin/form-messages', false)->getContent();
        expect(menuBadges($html))->toBe([]);
    });

    it('does not break the admin before the migration, nor a message when the cache is down', function () {
        inboxReader(['view']);
        $form = InboxForm::factory()->create();
        Cache::shouldReceive('memo')->andThrow(new RuntimeException('down'));
        InboxMessage::factory()->for($form, 'form')->create();
        Cache::clearResolvedInstances();
        expect(InboxMessage::query()->count())->toBe(1);
        app()->forgetInstance('cache');

        Schema::disableForeignKeyConstraints();
        Schema::drop('channel_deliveries');
        Schema::drop('inbox_messages');
        expect(app(Messages::class)->newCount())->toBeNull();
    });
});
