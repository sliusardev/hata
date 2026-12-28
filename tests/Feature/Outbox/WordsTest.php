<?php

use Hata\Channels\ChannelMessage;
use Hata\Outbox\Words;

require_once __DIR__.'/../../fixtures/Outbox/helpers.php';

beforeEach(fn () => bootOutbox());

it('replaces placeholders once, whatever the values hold', function () {
    $message = composed('reviews.new-team', review(['author' => '{rating} <b>x</b>', 'rating' => 4]));

    expect($message->short)->toBe('{rating} <b>x</b>: 4 of 5')
        ->and($message->letter->subject)->toBe('New review from {rating} <b>x</b>')
        ->and($message->letter->text)->toContain('{rating} <b>x</b>')
        ->and($message->letter->html)->toContain('{rating} &lt;b&gt;x&lt;/b&gt;')->not->toContain('<b>x</b>');
});

it('names the placeholders a message does not have', function () {
    expect(Words::unknown('{author} {total} {total} {Not one}', ['author' => 'Author']))->toBe(['total']);
});

it('takes line breaks out of a subject', function () {
    expect(composed('reviews.new-team', review(['author' => "A\r\nBcc: x"]))->letter->subject)->toBe('New review from A Bcc: x');
});

it('uses the default words of the language where a field is empty', function () {
    outgoingSetting('reviews.thanks-customer', ['texts' => ['uk' => ['subject' => 'Дякуємо, {author}!', 'intro' => '  ']]]);
    config(['hata.content.locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]], 'hata.content.default_locale' => 'en']);

    $letter = composed('reviews.thanks-customer', review(['locale' => 'uk']))->letter;

    expect($letter->subject)->toBe('Дякуємо, Olena!')
        ->and($letter->html)->toContain(__('acme-reviews::outgoing.customer.intro', locale: 'uk'));
});

it('names a placeholder typed with capitals, spaces or other letters', function () {
    expect(Words::unknown('{Name} { total } {імʼя} {name} {"a": 1}', ['name' => '']))->toBe(['Name', ' total ', 'імʼя']);
});

it('formats a short text by the site\'s words alone, and leaves out a line with nothing in it', function () {
    $text = "*Order {n}*\n`{phone}`\nNote: {note}\n\n\n{goods}\n2 * 2 * 2";
    $short = Words::fillShort($text, ['n' => '7 *x* & <b>', 'phone' => '`+380`', 'note' => ' ', 'goods' => "a\nb"]);
    $message = new ChannelMessage('Title', short: $short);

    expect($message->html())->toBe("<b>Order 7 *x* &amp; &lt;b&gt;</b>\n<code>`+380`</code>\n\na\nb\n2 * 2 * 2")
        ->and($message->text())->toBe("Order 7 *x* & <b>\n`+380`\n\na\nb\n2 * 2 * 2")
        ->and($message->html(10))->toMatch('~^<b>[^<]+…</b>$~u')
        ->and((new ChannelMessage('Title'))->html())->toBeNull();
});

it('does not let a value bring marks of its own', function () {
    expect((new ChannelMessage('Title', short: Words::fillShort('{a}', ['a' => "x\u{E001}y\u{E003}z"])))->html())->toBe('xyz');
});
