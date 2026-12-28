<?php

use Hata\Enums\MessageStatus;
use Hata\Events\FormMessageReceived;
use Hata\Inbox\ReceiveMessage;
use Hata\Inbox\SubmissionRefused;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

/**
 * The only message stored.
 */
function storedMessage(): InboxMessage
{
    return InboxMessage::query()->sole();
}

describe('storing', function () {
    it('stores what an HTML form sends, exactly as typed, and numbers it', function () {
        $form = InboxForm::factory()->create();
        $data = ['name' => 'Оля', 'message' => "  a\r\n<b> ", 'phone' => ''];

        $this->post("/f/{$form->code}", $data, ['Referer' => 'http://localhost/contacts', 'User-Agent' => 'Browser'])
            ->assertStatus(303)
            ->assertRedirect("/f/{$form->code}/thanks")
            ->assertHeaderMissing('Set-Cookie');
        $this->post("/f/{$form->code}", ['name' => 'Second'])->assertStatus(303);

        [$first, $second] = InboxMessage::query()->orderBy('id')->get()->all();

        expect($first->data)->toBe($data)
            ->and($first->number)->toBe(1)
            ->and($first->status)->toBe(MessageStatus::New)
            ->and($first->page_url)->toBe('http://localhost/contacts')
            ->and($first->user_agent)->toBe('Browser')
            ->and($first->created_at)->not->toBeNull()
            ->and($first->read_at)->toBeNull()
            ->and($first->search_text)->toContain('оля')
            ->and($second->number)->toBe(2)
            ->and($form->fresh()->last_number)->toBe(2);
    });

    it('keeps the language of the page', function (array $headers, ?string $locale) {
        config(['hata.content.locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]], 'hata.content.default_locale' => 'en']);
        $form = InboxForm::factory()->create();

        $this->post("/f/{$form->code}", ['name' => 'a'], $headers);

        expect(storedMessage()->locale)->toBe($locale);
    })->with([
        'its prefix' => [['Referer' => 'http://localhost/uk/contacts'], 'uk'],
        'no prefix' => [['Referer' => 'http://localhost/contacts', 'Accept-Language' => 'uk'], 'en'],
        'another site' => [['Referer' => 'https://example.com/uk', 'Accept-Language' => 'xx,uk;q=0.8'], 'uk'],
        'none the site has' => [['Accept-Language' => 'xx'], null],
    ]);

    it('tells the site\'s code, not about a caught bot, and a listener that fails costs nothing', function () {
        $heard = [];
        Event::listen(function (FormMessageReceived $event) use (&$heard): void {
            $heard[] = [$event->message->form->key, $event->message->number];

            throw new RuntimeException('a listener');
        });
        $form = InboxForm::factory()->create(['key' => 'contact']);

        $this->postJson("/f/{$form->code}", ['name' => 'a'])->assertOk();
        $this->postJson("/f/{$form->code}", ['name' => 'a', '_gotcha' => 'x'])->assertOk();

        expect($heard)->toBe([['contact', 1]]);
    });

    it('numbers each form on its own and leaves the form\'s own dates alone', function () {
        $form = InboxForm::factory()->create(['updated_at' => '2026-01-01 00:00:00']);
        $other = InboxForm::factory()->create();

        $this->post("/f/{$form->code}", ['name' => 'a']);
        $this->post("/f/{$other->code}", ['name' => 'b']);

        expect(InboxMessage::query()->pluck('number')->all())->toBe([1, 1])
            ->and($form->fresh()->updated_at->toDateString())->toBe('2026-01-01');
    });

    it('keeps the order of the fields', function () {
        $form = InboxForm::factory()->create();

        $this->post("/f/{$form->code}", ['subject' => '1', 'b' => '2', 'aa' => '3']);

        expect(array_keys(storedMessage()->data))->toBe(['subject', 'b', 'aa']);
    });

    it('answers a script with JSON', function () {
        $form = InboxForm::factory()->create();

        $this->postJson("/f/{$form->code}", ['name' => ' Оля ', 'age' => 5, 'agree' => true, 'phone' => null])
            ->assertOk()->assertExactJson(['ok' => true, 'number' => 1]);
        $this->post("/f/{$form->code}", ['name' => 'a'], ['Accept' => 'application/json'])
            ->assertOk()->assertExactJson(['ok' => true, 'number' => 2]);
        $this->post("/f/{$form->code}", ['name' => 'a'], ['Sec-Fetch-Mode' => 'cors'])
            ->assertOk()->assertExactJson(['ok' => true, 'number' => 3]);
        $this->post("/f/{$form->code}", ['name' => 'a'], ['Sec-Fetch-Mode' => 'navigate'])->assertStatus(303);

        expect(InboxMessage::query()->orderBy('id')->first()->data)->toBe(['name' => ' Оля ', 'age' => '5', 'agree' => 'true', 'phone' => '']);
    });

    it('keeps checkbox groups and nested names', function () {
        $form = InboxForm::factory()->create();

        $this->post("/f/{$form->code}", ['days' => ['1', '2'], 'address' => ['home' => ['city' => 'Львів']]]);

        expect(storedMessage()->data)->toBe(['days' => ['1', '2'], 'address' => ['home' => ['city' => 'Львів']]]);
    });

    it('stores text that is not UTF-8 readable, never a 500', function () {
        $form = InboxForm::factory()->create();

        $this->post("/f/{$form->code}", ['name' => "\xcf\xf0\xe8", "\xcf" => ["\xe8"]], ['User-Agent' => "x\xff", 'Referer' => "http://localhost/\xff"])->assertStatus(303);

        expect(storedMessage()->data)->toBe(['name' => 'При', 'П' => ['и']]);
    });

    it('stores a null byte without failing', function () {
        $form = InboxForm::factory()->create();

        $this->postJson("/f/{$form->code}", ['name' => "a\0b"])->assertOk();

        expect(storedMessage()->data)->toBe(['name' => "a\0b"])->and(storedMessage()->search_text)->toBe('ab');
    });

    it('takes the fields from the body, not from the address, and ignores files', function () {
        $form = InboxForm::factory()->create();

        $this->call('POST', "/f/{$form->code}?utm=1", ['name' => 'a'], [], ['cv' => UploadedFile::fake()->create('cv.pdf', 5)])->assertStatus(303);

        expect(storedMessage()->data)->toBe(['name' => 'a']);
    });

    it('never stores the full address of the visitor', function () {
        $form = InboxForm::factory()->create();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->post("/f/{$form->code}", ['name' => 'a']);

        expect(storedMessage()->ip)->toBe('203.0.113.0')
            ->and(json_encode(DB::table('inbox_messages')->get()))->not->toContain('203.0.113.77');
    });

    it('refuses for a form deleted while the message was on its way', function () {
        $form = InboxForm::factory()->create();
        InboxForm::query()->delete();

        expect(fn () => app(ReceiveMessage::class)->handle($form, Request::create('/', 'POST', ['name' => 'a'])))
            ->toThrow(fn (SubmissionRefused $refusal) => expect($refusal->status)->toBe(404));
    });

    it('costs at most five queries before the answer', function () {
        // a site reads them as it boots
        app(SiteSettings::class)->stored();
        $form = InboxForm::factory()->create();
        $queries = null;
        // the bell's come after it
        Event::listen(function (RequestHandled $event) use (&$queries): void {
            $queries = count(DB::getQueryLog());
        });
        DB::enableQueryLog();

        $this->post("/f/{$form->code}", ['name' => 'a']);

        expect($queries)->toBeGreaterThan(0)->toBeLessThanOrEqual(5);
    });
});

describe('refusals', function () {
    it('answers 404 for no such form, in either form of answer', function (string $code) {
        $this->postJson("/f/{$code}", ['name' => 'a'])->assertNotFound()->assertExactJson(['ok' => false, 'error' => 'not_found']);
        $this->post("/f/{$code}", ['name' => 'a'])->assertNotFound();
    })->with(['aaaaaaaa', 'short', 'not-a-code']);

    it('tells apart the letter case of a code', function () {
        InboxForm::factory()->create(['code' => 'aBcDeFgH']);

        $this->postJson('/f/AbCdEfGh', ['name' => 'a'])->assertNotFound();
    });

    it('refuses what a form does not take', function (array $form, mixed $data, array $headers, int $status, string $error) {
        $form = InboxForm::factory()->create($form);

        $this->postJson("/f/{$form->code}", $data, $headers)->assertStatus($status)->assertExactJson(['ok' => false, 'error' => $error]);

        expect(InboxMessage::query()->count())->toBe(0);
    })->with([
        'switched off' => [['is_active' => false], ['a' => 'b'], [], 410, 'inactive'],
        'a foreign origin' => [['allowed_domains' => ['example.com']], ['a' => 'b'], ['Origin' => 'https://evil.test', 'Referer' => 'https://example.com/'], 403, 'domain'],
        'a foreign referer' => [['allowed_domains' => ['example.com']], ['a' => 'b'], ['Referer' => 'https://example.com.evil.test/'], 403, 'domain'],
        'no origin at all' => [['allowed_domains' => ['example.com']], ['a' => 'b'], [], 403, 'domain'],
        'an opaque origin' => [['allowed_domains' => ['example.com']], ['a' => 'b'], ['Origin' => 'null'], 403, 'domain'],
        'another site, with this one alone allowed' => [['own_site_only' => true, 'allowed_domains' => ['example.com']], ['a' => 'b'], ['Origin' => 'https://example.com', 'Sec-Fetch-Site' => 'cross-site'], 403, 'domain'],
        'a subdomain, with this site alone allowed' => [['own_site_only' => true], ['a' => 'b'], ['Origin' => 'https://blog.localhost', 'Sec-Fetch-Site' => 'same-site'], 403, 'domain'],
        'no page named, with this site alone allowed' => [['own_site_only' => true], ['a' => 'b'], [], 403, 'domain'],
        '51 fields' => [[], array_fill_keys(array_map(fn (int $i): string => "f{$i}", range(1, 51)), 'x'), [], 413, 'too_large'],
        'a long value' => [[], ['a' => str_repeat('x', 10241)], [], 413, 'too_large'],
        '65 KB in all' => [[], array_fill_keys(array_map(fn (int $i): string => "f{$i}", range(1, 13)), str_repeat('x', 5120)), [], 413, 'too_large'],
        'three levels' => [[], ['a' => ['b' => ['c' => ['d' => 'x']]]], [], 413, 'too_large'],
        'nothing filled in' => [[], ['a' => '', 'b' => " \n", 'c' => [''], '_token' => 'x'], [], 422, 'empty'],
    ]);

    it('refuses a JSON body that is not an object', function (string $body, string $error) {
        $form = InboxForm::factory()->create();

        $this->call('POST', "/f/{$form->code}", server: ['CONTENT_TYPE' => 'application/json'], content: $body)
            ->assertStatus(422)->assertExactJson(['ok' => false, 'error' => $error]);
    })->with([['"hi"', 'invalid'], ['[]', 'invalid'], ['{', 'invalid'], ['', 'invalid'], ['null', 'invalid'], ['{}', 'empty']]);

    it('takes 50 fields besides Hata\'s own', function () {
        $form = InboxForm::factory()->create();

        $this->postJson("/f/{$form->code}", [...array_fill_keys(array_map(fn (int $i): string => "f{$i}", range(1, 50)), 'x'), '_gotcha' => ''])->assertOk();
    });

    it('does not answer another method', function () {
        $form = InboxForm::factory()->create();

        $this->get("/f/{$form->code}?name=a")->assertStatus(405)->assertHeader('Allow', 'POST, OPTIONS');
        $this->put("/f/{$form->code}")->assertStatus(405);

        expect(InboxMessage::query()->count())->toBe(0);
    });

    it('limits a visitor to the form\'s number in ten minutes', function () {
        $form = InboxForm::factory()->create();
        $other = InboxForm::factory()->create();

        foreach (range(1, 5) as $i) {
            $this->postJson("/f/{$form->code}", ['a' => 'b'])->assertOk();
        }

        $this->postJson("/f/{$form->code}", ['a' => 'b'])->assertStatus(429)->assertJson(['error' => 'rate_limited']);
        $this->postJson("/f/{$other->code}", ['a' => 'b'])->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])->postJson("/f/{$form->code}", ['a' => 'b'])->assertOk();

        $this->travel(601)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->postJson("/f/{$form->code}", ['a' => 'b'])->assertOk();
    });

    it('takes the addresses of one IPv6 network for one visitor', function () {
        $form = InboxForm::factory()->create(['rate_limit' => 1]);
        $send = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson("/f/{$form->code}", ['a' => 'b']);

        $send('2001:db8:1:1::1')->assertOk();
        $send('2001:db8:1:1:ffff::2')->assertStatus(429);
        $send('2001:db8:1:2::1')->assertOk();
    });

    it('takes the message when the cache is down', function () {
        Event::fake([MessageLogged::class]);
        $this->mock(RateLimiter::class)->shouldReceive('hit')->andThrow(new RuntimeException('redis://user:secret@cache'));
        $form = InboxForm::factory()->create();

        $this->postJson("/f/{$form->code}", ['a' => 'b'])->assertOk();

        expect(storedMessage()->data)->toBe(['a' => 'b']);
        Event::assertDispatched(MessageLogged::class, fn (MessageLogged $log): bool => $log->level === 'warning' && ! str_contains($log->message.json_encode($log->context), 'secret'));
    });

    it('has a ceiling per form from everyone', function () {
        expect(config('hata.forms.max_per_minute'))->toBe(120);

        config(['hata.forms.max_per_minute' => 3]);
        $form = InboxForm::factory()->create();

        foreach (range(1, 4) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])->postJson("/f/{$form->code}", ['a' => 'b'])->assertStatus($i < 4 ? 200 : 429);
        }
    });

    it('tells a person what went wrong on a page of its own', function () {
        $form = InboxForm::factory()->create();

        $this->post("/f/{$form->code}", ['a' => ''])->assertStatus(422)
            ->assertSee(__('hata::inbox.refused.empty', locale: 'en'))
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertHeaderMissing('Set-Cookie');
    });
});

describe('allowed domains', function () {
    it('lets an allowed domain in, and the site itself', function (array $headers) {
        $form = InboxForm::factory()->create(['allowed_domains' => ['Example.com', 'https://www.shop.test/contacts', 'приклад.укр']]);

        $this->postJson("/f/{$form->code}", ['a' => 'b'], $headers)->assertOk();
    })->with([
        [['Origin' => 'https://www.example.com']],
        [['Origin' => 'https://shop.test:8443']],
        [['Referer' => 'https://example.com/page']],
        [['Origin' => 'https://xn--80aikifvh.xn--j1amh']],
        [['Origin' => 'http://localhost']],
    ]);

    it('takes messages from this site alone unless told otherwise', function (array $headers) {
        config(['app.url' => 'https://www.site.test']);
        $form = InboxForm::query()->create(['name' => 'Contact'])->fresh();

        expect($form->own_site_only)->toBeTrue();
        $this->postJson("/f/{$form->code}", ['a' => 'b'], $headers)->assertOk();
        $this->postJson("/f/{$form->code}", ['a' => 'b'], ['Origin' => 'https://example.com'])->assertForbidden();
    })->with([
        'its origin' => [['Origin' => 'http://localhost']],
        'its page' => [['Referer' => 'http://localhost/contacts']],
        'APP_URL, behind a proxy that changes the host' => [['Origin' => 'https://site.test']],
        'a page that hides its address' => [['Origin' => 'null', 'Sec-Fetch-Site' => 'same-origin']],
    ]);

    it('names an allowed origin to a script, also with a refusal, and no other', function () {
        $form = InboxForm::factory()->create(['allowed_domains' => ['example.com']]);
        $open = InboxForm::factory()->create();

        $this->postJson("/f/{$form->code}", ['a' => 'b'], ['Origin' => 'https://example.com'])->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://example.com')->assertHeader('Vary', 'Origin');
        $this->postJson("/f/{$form->code}", ['a' => ''], ['Origin' => 'https://example.com'])->assertStatus(422)
            ->assertHeader('Access-Control-Allow-Origin', 'https://example.com');
        $this->postJson("/f/{$form->code}", ['a' => 'b'], ['Origin' => 'https://evil.test'])->assertForbidden()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->postJson("/f/{$open->code}", ['a' => 'b'], ['Origin' => 'https://any.test'])
            ->assertHeader('Access-Control-Allow-Origin', 'https://any.test');
    });

    it('answers the browser\'s question before a JSON request', function () {
        $form = InboxForm::factory()->create(['allowed_domains' => ['example.com']]);

        $this->call('OPTIONS', "/f/{$form->code}", server: ['HTTP_ORIGIN' => 'https://example.com'])->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://example.com')
            ->assertHeader('Access-Control-Allow-Methods', 'POST')
            ->assertHeader('Access-Control-Allow-Headers', 'Accept, Content-Type, X-Requested-With');
        $this->call('OPTIONS', "/f/{$form->code}", server: ['HTTP_ORIGIN' => 'https://evil.test'])->assertNoContent()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->call('OPTIONS', '/f/aaaaaaaa')->assertNotFound();
    });
});

describe('a caught bot', function () {
    it('gets the answer a person gets, and its message is spam', function (array $headers) {
        $form = InboxForm::factory()->create();
        $other = InboxForm::factory()->create();
        $answer = fn (InboxForm $form, array $data): array => (function () use ($form, $data, $headers): array {
            $response = $this->post("/f/{$form->code}", $data, $headers);
            // Symfony puts a removed date back, and a second may pass between the two
            $headers = Arr::except($response->headers->all(), 'date');

            return [$response->status(), str_replace($form->code, 'CODE', serialize($headers)), str_replace($form->code, 'CODE', (string) $response->getContent())];
        })();

        $this->freezeTime();
        $person = $answer($form, ['name' => 'a', '_gotcha' => '', '_token' => 'x']);
        $bot = $answer($other, ['name' => 'a', '_gotcha' => 'http://spam', '_token' => 'x']);

        expect($bot)->toBe($person)
            ->and($other->messages()->sole()->status)->toBe(MessageStatus::Spam)
            ->and($other->messages()->sole()->data)->toBe(['name' => 'a'])
            ->and($form->messages()->sole()->status)->toBe(MessageStatus::New)
            ->and($form->messages()->sole()->data)->toBe(['name' => 'a']);
    })->with(['a page' => [[]], 'a script' => [['Accept' => 'application/json', 'Origin' => 'https://any.test']]]);

    it('is not told that it filled in nothing else', function () {
        $form = InboxForm::factory()->create();

        $this->postJson("/f/{$form->code}", ['name' => '', '_gotcha' => 'x'])->assertOk();
    });
});

describe('after sending', function () {
    it('goes to the form\'s own address, never to one from the request', function () {
        $form = InboxForm::factory()->create(['redirect_url' => 'https://example.com/done']);
        $plain = InboxForm::factory()->create();

        $this->post("/f/{$form->code}", ['a' => 'b', '_redirect' => 'https://evil.test'])->assertStatus(303)->assertRedirect('https://example.com/done');
        $this->post("/f/{$plain->code}", ['a' => 'b', '_redirect' => 'https://evil.test'])->assertRedirect("/f/{$plain->code}/thanks");
    });
});
