<?php

use Hata\Forms\Components\Textarea;
use Hata\Forms\FormPlace;
use Hata\Inbox\Channels\EmailChannel;
use Hata\Inbox\DeliveryFailed;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mime\Email;

uses(RefreshDatabase::class);

function mailedMessage(array $data, array $form = []): InboxMessage
{
    return InboxMessage::factory()->for(InboxForm::factory()->create(['name' => 'Contact', ...$form]), 'form')
        ->create(['number' => 1, 'data' => $data, 'page_url' => 'https://example.com/contacts?a=1&b=2']);
}

/**
 * The letter that left through the `array` transport.
 */
function sentLetter(InboxMessage $message, array $settings = ['recipients' => ['a@example.com', 'b@example.com']]): Email
{
    app(EmailChannel::class)->send($message, $settings);
    $letters = Mail::mailer()->getSymfonyTransport()->messages();
    expect($letters)->toHaveCount(1);

    return $letters[0]->getOriginalMessage();
}

it('sends the fields to the recipients as HTML and text', function () {
    $letter = sentLetter(mailedMessage(['name' => 'Оля', 'mail' => 'not an address', 'email' => ' olya@example.com ', 'other' => 'x@example.com', 'message' => "a\n<b>&", 'days' => ['1', '2'], 'phone' => '', '<i>' => 'x']));

    expect(array_map(fn ($address): string => $address->getAddress(), $letter->getTo()))->toBe(['a@example.com', 'b@example.com'])
        ->and($letter->getSubject())->toBe('New message #1: Contact')
        ->and(array_map(fn ($address): string => $address->getAddress(), $letter->getReplyTo()))->toBe(['olya@example.com'])
        ->and($letter->getHtmlBody())->toContain('Оля')->toContain('&lt;b&gt;&amp;')->toContain('<br')->toContain('1, 2')->toContain('&lt;i&gt;')
        ->not->toContain('<b>')->not->toContain('<i>')->not->toContain('phone')
        ->and($letter->getTextBody())->toContain('Оля')->toContain("a\n<b>&")->toContain('days: 1, 2')->toContain('https://example.com/contacts?a=1&b=2');
});

it('has no Reply-To without a valid address, and one the mailer refuses is not tried', function (array $data) {
    expect(sentLetter(mailedMessage($data))->getReplyTo())->toBe([]);
})->with([[['name' => 'a']], [['email' => "a@example.com\r\nBcc: x@example.com"]], [['email' => '']]]);

it('is written in the site\'s language, not the one of the request', function () {
    config(['hata.content.interface_default' => 'uk']);
    app()->setLocale('en');

    expect(sentLetter(mailedMessage(['name' => 'a']))->getSubject())->toBe(__('hata::inbox.mail.subject', ['number' => 1, 'form' => 'Contact'], 'uk'))
        ->and(app()->getLocale())->toBe('en');
});

it('links to the message only when the admin has its page, on the site\'s own address', function () {
    $message = mailedMessage(['name' => 'a']);
    expect(app(EmailChannel::class)->adminUrl($message))->toBeNull();

    Route::get('/admin/form-messages/{record}/edit', fn () => '')->name('admin.form-messages.edit');
    Route::getRoutes()->refreshNameLookups();
    config(['app.url' => 'https://site.test/']);

    // whatever host the visitor's request named
    expect(app(EmailChannel::class)->adminUrl($message))->toBe("https://site.test/admin/form-messages/{$message->id}/edit")
        ->and(sentLetter($message)->getHtmlBody())->toContain("https://site.test/admin/form-messages/{$message->id}/edit");
});

it('says what the mail server answered, without its words', function (Throwable $exception, string $reason, ?int $code) {
    Mail::shouldReceive('to->locale->send')->andThrow($exception);

    expect(fn () => app(EmailChannel::class)->send(mailedMessage(['name' => 'a']), ['recipients' => ['a@example.com']]))
        ->toThrow(fn (DeliveryFailed $failure) => expect($failure->getMessage())->toBe($reason)->and($failure->responseCode)->toBe($code));
})->with([
    'refused' => [new UnexpectedResponseException('550 the text of the message', 550), 'hata::inbox.errors.mail_refused', 550],
    'unreachable' => [new TransportException('user:password@smtp'), 'hata::inbox.errors.mail', null],
]);

it('fails without recipients, for good', function () {
    expect(fn () => app(EmailChannel::class)->send(mailedMessage(['name' => 'a']), []))
        ->toThrow(fn (DeliveryFailed $failure) => expect($failure->final)->toBeTrue());
});

it('takes the recipients one a line', function () {
    [$field] = app(EmailChannel::class)->schema();
    $passes = fn (string $value): bool => Validator::make(['r' => $value], ['r' => $field->validationRules()])->passes();

    expect($field)->toBeInstanceOf(Textarea::class)
        ->and($field->problemIn(FormPlace::RelationManager))->toBeNull()
        ->and($field->dehydrateState(" a@example.com\r\n\nb@example.com, a@example.com"))->toBe(['a@example.com', 'b@example.com'])
        ->and($field->formatState(['a@example.com', 'b@example.com']))->toBe("a@example.com\nb@example.com")
        ->and($passes("a@example.com\nb@example.com"))->toBeTrue()
        ->and($passes("a@example.com\nwrong"))->toBeFalse()
        ->and($passes(implode("\n", array_map(fn (int $i): string => "a{$i}@example.com", range(1, 21)))))->toBeFalse()
        ->and(app(EmailChannel::class)->target(['recipients' => ['a@example.com', 'b@example.com']]))->toBe('a@example.com, b@example.com');
});
