<?php

use Hata\Channels\Deliverer;
use Hata\Channels\DeliveryFailed;
use Hata\Channels\HostResolver;
use Hata\Channels\WebhookChannel;
use Hata\Enums\DeliveryStatus;
use Hata\Forms\FormPlace;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Tests\Fixtures\Inbox\FakeHostResolver;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    app()->instance(HostResolver::class, new FakeHostResolver([
        'hook.test' => ['93.184.216.34'],
        'inside.test' => ['10.0.0.5'],
    ]));
});

function hookDelivery(array $settings = [], array $data = ['name' => 'Оля']): ChannelDelivery
{
    $form = InboxForm::factory()->create(['name' => 'Contact', 'key' => 'contact']);
    $channel = ChannelConnection::factory()->usedBy($form)->create(['type' => 'webhook', 'settings' => ['url' => 'https://hook.test/in?key=QUERYSECRET', ...$settings]]);

    return ChannelDelivery::factory()->create([
        'subject_id' => InboxMessage::factory()->for($form, 'form')->state(['number' => 7, 'data' => $data, 'page_url' => 'https://example.com/']),
        'channel_id' => $channel->id,
        'type' => 'webhook',
    ]);
}

it('posts the message as signed JSON', function () {
    Http::fake(['*' => Http::response('', 201)]);
    $this->freezeSecond();
    $delivery = hookDelivery(['secret' => 'S3CRET'], ['name' => 'Оля', 'days' => ['1', '2']]);

    expect(app(Deliverer::class)->deliver($delivery))->toBeTrue()->and($delivery->fresh()->response_code)->toBe(201);

    $form = $delivery->subject->form;
    Http::assertSent(function (Request $request) use ($form, $delivery): bool {
        $timestamp = (string) now()->getTimestamp();

        expect($request->method())->toBe('POST')
            ->and($request->url())->toBe('https://hook.test/in?key=QUERYSECRET')
            ->and($request->header('Content-Type'))->toBe(['application/json'])
            ->and(json_decode($request->body(), true))->toBe([
                'event' => 'message.created',
                'form' => ['code' => $form->code, 'key' => 'contact', 'name' => 'Contact'],
                'message' => ['number' => 7, 'created_at' => $delivery->subject->created_at->toIso8601String(), 'page_url' => 'https://example.com/', 'locale' => null, 'data' => ['name' => 'Оля', 'days' => ['1', '2']]],
            ])
            ->and($request->header('X-Hata-Timestamp'))->toBe([$timestamp])
            ->and($request->header('X-Hata-Signature'))->toBe([hash_hmac('sha256', $timestamp.'.'.$request->body(), 'S3CRET')])
            ->and($request->hasHeader('Authorization'))->toBeFalse();

        return true;
    });
    Http::assertSentCount(1);
});

it('sends empty fields as an object and no signature without a secret', function () {
    Http::fake(['*' => Http::response()]);
    app(Deliverer::class)->deliver(hookDelivery(data: []));

    Http::assertSent(fn (Request $request): bool => str_contains($request->body(), '"data":{}') && ! $request->hasHeader('X-Hata-Signature') && ! $request->hasHeader('X-Hata-Timestamp'));
});

it('authorizes itself', function (array $settings, ?string $header) {
    Http::fake(['*' => Http::response()]);
    app(Deliverer::class)->deliver(hookDelivery($settings));

    Http::assertSent(fn (Request $request): bool => $request->header('Authorization') === ($header === null ? [] : [$header]));
})->with([
    'none, whatever is left from before' => [['authorization' => 'none', 'token' => 'T'], null],
    'Bearer' => [['authorization' => 'bearer', 'token' => 'T'], 'Bearer T'],
    'Basic' => [['authorization' => 'basic', 'username' => 'u', 'password' => 'p'], 'Basic '.base64_encode('u:p')],
]);

it('connects only to the checked address, past any proxy, and follows no redirect', function () {
    $seen = null;
    Http::fake(function (Request $request, array $options) use (&$seen) {
        $seen = $options;

        return Http::response();
    });

    app(Deliverer::class)->deliver(hookDelivery());

    expect($seen['curl'][CURLOPT_RESOLVE])->toBe(['hook.test:443:93.184.216.34'])
        ->and($seen['proxy'])->toBe('')
        ->and($seen['allow_redirects'])->toBeFalse()
        ->and($seen['timeout'])->toBe(10);
});

it('takes anything but a 2xx for a failure', function (int $status) {
    Http::fake(['*' => Http::response('SECRETBODY', $status, ['Location' => 'http://127.0.0.1/'])]);
    $delivery = hookDelivery();

    expect(app(Deliverer::class)->deliver($delivery))->toBeFalse()
        ->and($delivery->fresh())->status->toBe(DeliveryStatus::Pending)->response_code->toBe($status)
        ->and($delivery->fresh()->errorText())->toBe(__('hata::inbox.errors.http', ['code' => $status]))->toContain((string) $status);
    Http::assertSentCount(1);
})->with([500, 302, 404]);

it('keeps every secret out of the row and the log', function () {
    $logged = '';
    Event::listen(function (MessageLogged $event) use (&$logged): void {
        $logged .= $event->message.json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
    });
    Http::fake(fn () => throw new ConnectionException('cURL error 28 for https://hook.test/in?key=QUERYSECRET T0KEN'));
    $delivery = hookDelivery(['authorization' => 'bearer', 'token' => 'T0KEN', 'secret' => 'S3CRET']);

    app(Deliverer::class)->deliver($delivery);

    expect($delivery->fresh()->errorText())->toBe(__('hata::inbox.errors.unreachable'))
        ->and($delivery->fresh()->error.$logged)->not->toContain('QUERYSECRET')->not->toContain('T0KEN')->not->toContain('S3CRET');
});

it('refuses a private address when sending, and tries again later', function () {
    Http::fake();
    $delivery = hookDelivery(['url' => 'http://inside.test/']);

    app(Deliverer::class)->deliver($delivery);

    expect($delivery->fresh())->status->toBe(DeliveryStatus::Pending)->error->toBe('hata::inbox.errors.address');
    Http::assertNothingSent();
});

it('shows where it goes without anything secret', function (string $url, string $target) {
    expect(app(WebhookChannel::class)->target(['url' => $url]))->toBe($target);
})->with([
    ['https://user:pass@hook.test/services/T0/B0?key=x#y', 'https://hook.test/…'],
    ['http://hook.test:8080', 'http://hook.test:8080'],
    ['http://hook.test?key=x', 'http://hook.test/…'],
    ['not an address', ''],
]);

it('checks the address when it is saved', function () {
    $fields = collect(app(WebhookChannel::class)->schema())->keyBy('name');
    $passes = fn (string $url): bool => Validator::make(['url' => $url], ['url' => $fields['url']->validationRules()])->passes();

    expect($passes('https://hook.test/in'))->toBeTrue()
        ->and($passes('https://inside.test/in'))->toBeFalse()
        ->and($passes('http://127.0.0.1/'))->toBeFalse()
        ->and($passes('ftp://hook.test/'))->toBeFalse()
        ->and($fields->map(fn ($field) => $field->problemIn(FormPlace::RelationManager))->filter()->all())->toBe([])
        ->and($fields->filter(fn ($field): bool => $field->isPassword ?? false)->keys()->all())->toBe(['token', 'password', 'secret']);
});

it('fails for good without an address', function () {
    expect(fn () => app(WebhookChannel::class)->send(hookDelivery()->subject->toChannelMessage(), []))
        ->toThrow(fn (DeliveryFailed $failure) => expect($failure->final)->toBeTrue());
});

it('takes a long address and a long token, up to a limit', function () {
    app()->instance(HostResolver::class, new FakeHostResolver(['hooks.example.com' => ['93.184.216.34']]));
    $fields = collect(app(WebhookChannel::class)->schema())->keyBy('name');
    $passes = fn (string $name, string $value): bool => Validator::make([$name => $value], [$name => $fields[$name]->validationRules()])->passes();
    $url = 'https://hooks.example.com/?key=';

    expect($passes('url', $url.str_repeat('a', 2000)))->toBeTrue()
        ->and($passes('url', $url.str_repeat('a', 2048)))->toBeFalse()
        ->and($passes('token', str_repeat('a', 4096)))->toBeTrue()
        ->and($passes('token', str_repeat('a', 4097)))->toBeFalse();
});
