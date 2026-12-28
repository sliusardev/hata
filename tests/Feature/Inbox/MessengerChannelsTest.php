<?php

use Hata\Channels\ChannelMessage;
use Hata\Channels\Deliverer;
use Hata\Channels\DeliveryFailed;
use Hata\Channels\Person;
use Hata\Channels\SlackChannel;
use Hata\Channels\TelegramChannel;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Outbox\Words;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const BOT_TOKEN = '123456:AAE-secret_token';
const SLACK_URL = 'https://hooks.slack.com/services/T000/B000/slackSECRET';

beforeEach(function () {
    Http::preventStrayRequests();
    config(['app.url' => 'https://site.test']);
});

function messengerDelivery(string $type, array $settings, array $data = ['name' => 'Оля'], ?string $person = null): ChannelDelivery
{
    $form = InboxForm::factory()->create(['name' => 'Contact']);

    return ChannelDelivery::factory()->create([
        'subject_id' => InboxMessage::factory()->for($form, 'form')->state(['number' => 7, 'data' => $data, 'page_url' => 'https://example.com/']),
        'channel_id' => ChannelConnection::factory()->usedBy($form)->create(['type' => $type, 'settings' => $settings])->id,
        'type' => $type,
        'person' => $person,
    ]);
}

function telegramDelivery(array $settings = [], array $data = ['name' => 'Оля']): ChannelDelivery
{
    return messengerDelivery('telegram', ['token' => BOT_TOKEN, 'people' => [['id' => '-1001', 'name' => 'Sales', 'about' => null, 'chosen' => true]], ...$settings], $data, '-1001');
}

function utf16Length(string $text): int
{
    return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
}

describe('the text', function () {
    it('has the form, the fields, the page and a link', function () {
        $message = messengerDelivery('slack', [], ['name' => 'Оля', 'empty' => '', 'text' => '<b>&'])->subject;

        expect($message->toChannelMessage()->text())->toBe("New message #7: Contact\n\nname: Оля\ntext: <b>&\n\nSent from the page: https://example.com/\nOpen the message: https://site.test/admin/form-messages/{$message->id}/edit");
    });

    it('is cut to the limit between whole characters, the link kept', function (string $character) {
        $message = messengerDelivery('slack', [], ['text' => str_repeat($character, 5000)])->subject;

        foreach (range(990, 1000) as $max) {
            $text = $message->toChannelMessage()->text($max);
            $body = explode("\n\n", $text)[1];

            expect(utf16Length($text))->toBeLessThanOrEqual($max)->toBeGreaterThan($max - 30)
                ->and($text)->toEndWith("/admin/form-messages/{$message->id}/edit")
                ->and($body)->toMatch('/^text: ('.preg_quote($character, '/').')+…$/uD');
        }
    })->with(['a', 'ї', '😀', "e\u{301}", '👩‍👩‍👧']);

    it('leaves out the address of a page that would take the room of the fields', function () {
        $message = messengerDelivery('slack', [], ['text' => str_repeat('a', 5000)])->subject;
        $message->page_url = 'https://example.com/'.str_repeat('😀', 2028);
        $text = $message->toChannelMessage()->text(4096);

        expect(utf16Length($text))->toBe(4096)
            ->and($text)->not->toContain('example.com')
            ->and($text)->toEndWith("/admin/form-messages/{$message->id}/edit");

        $message->page_url = 'https://example.com/'.str_repeat('a', 2028);
        expect($message->toChannelMessage()->text(4000))->toContain($message->page_url);
    });
});

describe('telegram', function () {
    it('finds who wrote to the bot, the groups it is in, and not who blocked it', function () {
        $update = fn (string $kind, array $chat, array $more = []): array => ['update_id' => 1, $kind => ['chat' => $chat, 'text' => 'private words', ...$more]];
        Http::fake([
            '*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'shop_bot']]),
            '*/getUpdates' => Http::response(['ok' => true, 'result' => [
                $update('message', ['id' => 5, 'type' => 'private', 'first_name' => ' Olena ', 'last_name' => 'K', 'username' => 'olena']),
                $update('message', ['id' => 5, 'type' => 'private', 'first_name' => 'Olena', 'username' => 'olena']),
                $update('message', ['id' => 6, 'type' => 'private', 'first_name' => 'Gone']),
                $update('my_chat_member', ['id' => 6, 'type' => 'private', 'first_name' => 'Gone'], ['new_chat_member' => ['status' => 'kicked']]),
                $update('my_chat_member', ['id' => -100123, 'type' => 'supergroup', 'title' => 'Sales'], ['new_chat_member' => ['status' => 'member']]),
                ['update_id' => 2, 'poll' => ['id' => 'x']],
            ]]),
        ]);

        $found = app(TelegramChannel::class)->findPeople(['token' => BOT_TOKEN]);

        expect($found->url)->toBe('https://t.me/shop_bot')
            ->and(array_map(fn (Person $person): array => [$person->id, $person->name, $person->about], $found->people))->toBe([
                ['5', 'Olena', '@olena'], ['-100123', 'Sales', __('hata::inbox.channels.telegram.group')],
            ]);
    });

    it('says when another service uses the bot', function () {
        Http::fake(['*/getMe' => Http::response(['ok' => true]), '*/getUpdates' => Http::response(['ok' => false, 'description' => 'Conflict'], 409)]);

        expect(fn () => app(TelegramChannel::class)->findPeople(['token' => BOT_TOKEN]))->toThrow(DeliveryFailed::class, 'hata::inbox.errors.telegram_busy');
    });

    it('gives each person chosen a delivery of their own, and repeats a failure for them alone', function () {
        Http::fake(fn (Request $request) => $request['chat_id'] === '6' ? Http::response(['ok' => false], 500) : Http::response(['ok' => true]));
        $form = InboxForm::factory()->create();
        $person = fn (string $id, bool $chosen): array => ['id' => $id, 'name' => 'P'.$id, 'about' => null, 'chosen' => $chosen];
        ChannelConnection::factory()->usedBy($form)->create(['type' => 'telegram', 'settings' => ['token' => BOT_TOKEN, 'people' => [$person('5', true), $person('6', true), $person('7', false)]]]);

        $this->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk();

        expect(ChannelDelivery::query()->orderBy('id')->get()->map(fn (ChannelDelivery $row): array => [$row->person, $row->target, $row->status->value])->all())
            ->toBe([['5', 'P5', 'sent'], ['6', 'P6', 'pending']]);

        $this->travel(2)->minutes();
        app(Deliverer::class)->due();
        Http::assertSentCount(3);
    });

    it('says that nobody is chosen, and sends nothing to who no longer is', function (array $people, ?string $person, string $reason) {
        Http::fake();
        $delivery = messengerDelivery('telegram', ['token' => BOT_TOKEN, 'people' => $people], person: $person);

        expect(app(Deliverer::class)->deliver($delivery))->toBeFalse()
            ->and($delivery->refresh()->status->value)->toBe('failed')->and($delivery->error)->toBe("hata::inbox.errors.{$reason}");
        Http::assertNothingSent();
    })->with([
        [[], null, 'nobody_chosen'],
        [[['id' => '5', 'name' => 'Olena', 'about' => null, 'chosen' => false]], '5', 'not_chosen'],
    ]);

    it('sends plain text to the person', function () {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);
        $delivery = telegramDelivery([], ['text' => '<b>*x*_&']);

        expect(app(Deliverer::class)->deliver($delivery))->toBeTrue();
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot'.BOT_TOKEN.'/sendMessage'
            && $request->data() === ['chat_id' => '-1001', 'text' => $delivery->subject->toChannelMessage()->text(), 'link_preview_options' => ['is_disabled' => true]]);
    });

    it('sends a short text formatted, with the link as a button', function () {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);
        $message = new ChannelMessage('Title', url: 'https://site.test/admin/x', short: Words::fillShort('*Order* <{n}>', ['n' => '7']));
        app(TelegramChannel::class)->send($message, ['token' => BOT_TOKEN, 'person' => '5']);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['text'] === '<b>Order</b> &lt;7&gt;' && $request['parse_mode'] === 'HTML'
            && $request['reply_markup'] === ['inline_keyboard' => [[['text' => 'Open', 'url' => 'https://site.test/admin/x']]]]);
    });

    it('sends the same as plain text when Telegram refuses the formatted one', function () {
        Http::fake(['*' => Http::sequence()->push(['ok' => false, 'description' => 'Bad Request: BUTTON_URL_INVALID'], 400)->push(['ok' => true, 'result' => []])]);
        $message = new ChannelMessage('Title', url: 'http://localhost/admin/x', short: Words::fillShort('*Order*', []));

        expect(app(TelegramChannel::class)->send($message, ['token' => BOT_TOKEN, 'person' => '5'])->responseCode ?? 200)->toBe(200);
        Http::assertSent(fn (Request $request): bool => $request['text'] === "Order\n\nOpen: http://localhost/admin/x" && ! isset($request['parse_mode']));
    });

    it('does not send twice after any other refusal', function (int $status) {
        Http::fake(['*' => Http::response(['ok' => false, 'description' => 'x'], $status)]);

        expect(fn () => app(TelegramChannel::class)->send(new ChannelMessage('Title', short: 'Order'), ['token' => BOT_TOKEN, 'person' => '5']))->toThrow(DeliveryFailed::class);
        Http::assertSentCount(1);
    })->with([401, 403, 500]);

    it('never sends more than 4096', function () {
        Http::fake(['*' => Http::response(['ok' => true])]);
        app(Deliverer::class)->deliver(telegramDelivery([], ['text' => str_repeat('😀', 6000)]));

        Http::assertSent(fn (Request $request): bool => utf16Length($request['text']) <= 4096 && str_contains($request['text'], '/admin/form-messages/'));
    });

    it('says why, without the token', function (int $status, array $answer, string $reason, bool $final) {
        Event::fake([MessageLogged::class]);
        Http::fake(['*' => Http::response(['ok' => false, 'error_code' => $status, 'description' => 'x', ...$answer], $status)]);
        $delivery = telegramDelivery();

        expect(app(Deliverer::class)->deliver($delivery))->toBeFalse();
        $delivery->refresh();
        expect($delivery->errorText())->toBe(__("hata::inbox.errors.{$reason}", ['code' => $status]))
            ->and($delivery->status->value)->toBe($final ? 'failed' : 'pending')
            ->and(json_encode($delivery->getAttributes()))->not->toContain('AAE-secret');
        Event::assertNotDispatched(MessageLogged::class, fn (MessageLogged $log): bool => str_contains($log->message.json_encode($log->context), 'AAE-secret'));
    })->with([
        [401, ['description' => 'Unauthorized'], 'telegram_token', true],
        [404, ['description' => 'Not Found'], 'telegram_token', true],
        [400, ['description' => 'Bad Request: chat not found'], 'telegram_chat', true],
        [400, ['parameters' => ['migrate_to_chat_id' => -1002]], 'telegram_moved', true],
        [403, ['description' => 'Forbidden: bot was kicked from the group chat'], 'telegram_access', true],
        [400, ['description' => 'Something '.BOT_TOKEN], 'http', false],
        [500, [], 'http', false],
    ]);

    it('says nothing of the address when there is no answer', function () {
        Event::fake([MessageLogged::class]);
        Http::fake(fn () => throw new ConnectionException('cURL error 28 for https://api.telegram.org/bot'.BOT_TOKEN.'/sendMessage'));
        $delivery = telegramDelivery();
        app(Deliverer::class)->deliver($delivery);

        expect($delivery->refresh()->errorText())->toBe(__('hata::inbox.errors.unreachable'));
        Event::assertNotDispatched(MessageLogged::class);
    });

    it('shows who is chosen, not the token', function () {
        $person = fn (string $name, bool $chosen): array => ['id' => '1', 'name' => $name, 'about' => null, 'chosen' => $chosen];
        expect(app(TelegramChannel::class)->target(['token' => BOT_TOKEN, 'people' => [$person('Olena', true), $person('Eve', false), $person('Ivan', true)]]))->toBe('Olena, Ivan');
    });
});

describe('slack', function () {
    it('sends the text so that nothing in it is a mention', function () {
        Http::fake(['*' => Http::response('ok')]);
        app(Deliverer::class)->deliver(messengerDelivery('slack', ['url' => SLACK_URL], ['text' => '<!channel> @here & <https://evil.test|click>']));

        Http::assertSent(fn (Request $request): bool => $request->url() === SLACK_URL
            && str_contains($request['text'], 'text: &lt;!channel&gt; @here &amp; &lt;https://evil.test|click&gt;')
            && $request['mrkdwn'] === false && ! isset($request['link_names']));
    });

    it('says why, without the address', function (int $status, string $answer, string $reason, bool $final) {
        Event::fake([MessageLogged::class]);
        Http::fake(['*' => Http::response($answer, $status)]);
        $delivery = messengerDelivery('slack', ['url' => SLACK_URL]);
        app(Deliverer::class)->deliver($delivery);
        $delivery->refresh();

        expect($delivery->errorText())->toBe(__("hata::inbox.errors.{$reason}", ['code' => $status]))
            ->and($delivery->status->value)->toBe($final ? 'failed' : 'pending')
            ->and(json_encode($delivery->getAttributes()))->not->toContain('slackSECRET');
        Event::assertNotDispatched(MessageLogged::class);
    })->with([
        [404, 'no_service', 'slack_gone', true], [410, 'channel_is_archived', 'slack_archived', true],
        [403, 'action_prohibited', 'slack_denied', true], [500, 'rollup_error', 'http', false],
    ]);

    it('calls no other host, whatever is stored', function () {
        Http::fake();
        $delivery = messengerDelivery('slack', ['url' => 'https://evil.test/services/T/B/x']);
        app(Deliverer::class)->deliver($delivery);

        Http::assertNothingSent();
        expect(app(SlackChannel::class)->target(['url' => SLACK_URL]))->not->toContain('T000')->not->toContain('SECRET');
    });
});

it('waits as long as it is asked to', function (string $type, array $settings, callable $answer, int $seconds) {
    $this->freezeSecond();
    Http::fake(['*' => $answer()]);
    $delivery = $type === 'telegram' ? telegramDelivery() : messengerDelivery($type, $settings);
    app(Deliverer::class)->deliver($delivery);
    $delivery->refresh();

    expect($delivery->errorText())->toBe(__('hata::inbox.errors.busy'))
        ->and((int) now()->diffInSeconds($delivery->next_attempt_at))->toBe($seconds);
})->with([
    'telegram' => ['telegram', [], fn () => Http::response(['ok' => false, 'parameters' => ['retry_after' => 300]], 429), 300],
    'slack' => ['slack', ['url' => SLACK_URL], fn () => Http::response('', 429, ['Retry-After' => '900']), 900],
    'less than the usual minute' => ['slack', ['url' => SLACK_URL], fn () => Http::response('', 429, ['Retry-After' => '5']), 60],
    'longer than a day' => ['slack', ['url' => SLACK_URL], fn () => Http::response('', 429, ['Retry-After' => '9999999']), 86400],
    'not said' => ['slack', ['url' => SLACK_URL], fn () => Http::response('', 429), 60],
]);
