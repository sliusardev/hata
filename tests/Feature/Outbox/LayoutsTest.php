<?php

use Acme\Reviews\Outgoing\NewTeamReview;
use Hata\Hata;
use Hata\Outbox\Layouts;
use Illuminate\Support\Facades\Log;

require_once __DIR__.'/../../fixtures/Outbox/helpers.php';

beforeEach(fn () => bootOutbox());

it('offers the site\'s layouts beside the package\'s, the same name replacing', function () {
    siteLayout('reviews.new-team', 'full', '<p>ours {{ $intro }}</p>');
    siteLayout('reviews.new-team', 'two-lines', '<p>two</p>');
    siteLayout('reviews.new-team', 'two-lines-text', 'two, plain');
    siteLayout('reviews.new-team', 'Not_A_Name', '<p>no</p>');

    expect(app(Layouts::class)->options(Hata::outbox()->message('reviews.new-team')))->toBe(['full' => 'Full', 'two-lines' => 'Two Lines'])
        ->and(composed('reviews.new-team')->letter->html)->toContain('<p>ours ');

    outgoingSetting(attributes: ['layout' => 'two-lines']);

    expect(composed('reviews.new-team')->letter)->html->toContain('<p>two</p>')->text->toContain('two, plain');
});

it('calls a layout as the message does, and as the site does first', function () {
    siteLayout('reviews.new-team', 'two-lines', '<p>two</p>');
    $message = new class extends NewTeamReview
    {
        public function layoutLabels(): array
        {
            return ['full' => 'Whole', 'two-lines' => 'Pair'];
        }
    };
    app('translator')->addLines(['hata_mail.reviews.new-team.full' => 'Ours'], app()->getLocale());

    expect(app(Layouts::class)->options($message))->toBe(['full' => 'Ours', 'two-lines' => 'Pair']);
});

it('falls back to the package\'s first layout when one is missing or throws', function (string $layout) {
    siteLayout('reviews.new-team', 'broken', '<p>{{ $nothing->here() }}</p>');
    outgoingSetting(attributes: ['layout' => $layout]);
    Log::spy();

    $letter = composed('reviews.new-team', review(['author' => 'Secret Name']))->letter;

    expect($letter->html)->toContain('Secret Name');
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $text, array $context): bool => $context['message'] === 'reviews.new-team'
        && $context['layout'] === $layout
        && ! str_contains($text.json_encode($context), 'Secret Name'));
})->with(['broken', 'deleted']);
