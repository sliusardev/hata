<?php

use Hata\Channels\SlackChannel;
use Hata\Channels\TelegramChannel;
use Hata\Inbox\Deliverer;
use Hata\Models\InboxChannel;
use Hata\Models\InboxDelivery;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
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

function messengerDelivery(string $type, array $settings, array $data = ['name' => 'Оля']): InboxDelivery
{
    $form = InboxForm::factory()->create(['name' => 'Contact']);

    return InboxDelivery::factory()->create([
        'message_id' => InboxMessage::factory()->for($form, 'form')->state(['number' => 7, 'data' => $data, 'page_url' => 'https://example.com/']),
        'channel_id' => InboxChannel::factory()->usedBy($form)->create(['type' => $type, 'settings' => $settings])->id,
        'type' => $type,
    ]);
}

function telegramDelivery(array $settings = [], array $data = ['name' => 'Оля']): InboxDelivery
{
    return messengerDelivery('telegram', ['token' => BOT_TOKEN, 'chat_id' => '-1001', ...$settings], $data);
}

function utf16Length(string $text): int
{
    return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
}

describe('the text', function () {
    it('has the form, the fields, the page and a link', function () {
        $message = messengerDelivery('slack', [], ['name' => 'Оля', 'empty' => '', 'text' => '<b>&'])->message;

        expect($message->toChannelMessage()->text())->toBe("New message #7: Contact\n\nname: Оля\ntext: <b>&\n\nSent from the page: https://example.com/\nOpen the message: https://site.test/admin/form-messages/{$message->id}/edit");
    });

    it('is cut to the limit between whole characters, the link kept', function (string $character) {
        $message = messengerDelivery('slack', [], ['text' => str_repeat($character, 5000)])->message;

        foreach (range(990, 1000) as $max) {
            $text = $message->toChannelMessage()->text($max);
            $body = explode("\n\n", $text)[1];

            expect(utf16Length($text))->toBeLessThanOrEqual($max)->toBeGreaterThan($max - 30)
                ->and($text)->toEndWith("/admin/form-messages/{$message->id}/edit")
                ->and($body)->toMatch('/^text: ('.preg_quote($character, '/').')+…$/uD');
        }
    })->with(['a', 'ї', '😀', "e\u{301}", '👩‍👩‍👧']);

    it('leaves out the address of a page that would take the room of the fields', function () {
        $message = messengerDelivery('slack', [], ['text' => str_repeat('a', 5000)])->message;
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
    it('sends plain text to the chat', function () {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => []])]);
        $delivery = telegramDelivery(['topic_id' => 12], ['text' => '<b>*x*_&']);

        expect(app(Deliverer::class)->deliver($delivery))->toBeTrue();
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot'.BOT_TOKEN.'/sendMessage'
            && $request->data() === ['chat_id' => '-1001', 'message_thread_id' => 12, 'text' => $delivery->message->toChannelMessage()->text(), 'link_preview_options' => ['is_disabled' => true]]);
    });

    it('leaves out an empty topic and never sends more than 4096', function () {
        Http::fake(['*' => Http::response(['ok' => true])]);
        app(Deliverer::class)->deliver(telegramDelivery([], ['text' => str_repeat('😀', 6000)]));

        Http::assertSent(fn (Request $request): bool => ! isset($request['message_thread_id']) && utf16Length($request['text']) <= 4096 && str_contains($request['text'], '/admin/form-messages/'));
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
        [400, ['description' => 'Bad Request: message thread not found'], 'telegram_topic', true],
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

    it('shows the chat, not the token', function () {
        expect(app(TelegramChannel::class)->target(['token' => BOT_TOKEN, 'chat_id' => '-1001', 'topic_id' => 3]))->toBe('-1001 / 3');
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
    $delivery = messengerDelivery($type, $settings);
    app(Deliverer::class)->deliver($delivery);
    $delivery->refresh();

    expect($delivery->errorText())->toBe(__('hata::inbox.errors.busy'))
        ->and((int) now()->diffInSeconds($delivery->next_attempt_at))->toBe($seconds);
})->with([
    'telegram' => ['telegram', ['token' => BOT_TOKEN, 'chat_id' => '1'], fn () => Http::response(['ok' => false, 'parameters' => ['retry_after' => 300]], 429), 300],
    'slack' => ['slack', ['url' => SLACK_URL], fn () => Http::response('', 429, ['Retry-After' => '900']), 900],
    'less than the usual minute' => ['slack', ['url' => SLACK_URL], fn () => Http::response('', 429, ['Retry-After' => '5']), 60],
    'longer than a day' => ['slack', ['url' => SLACK_URL], fn () => Http::response('', 429, ['Retry-After' => '9999999']), 86400],
    'not said' => ['slack', ['url' => SLACK_URL], fn () => Http::response('', 429), 60],
]);
