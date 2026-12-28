<?php

use Acme\Reviews\Outgoing\ThanksCustomer;
use Acme\Reviews\Resources\ReviewResource;
use App\Models\User;
use Hata\Channels\ChannelMail;
use Hata\Channels\LetterMail;
use Hata\Enums\DeliveryStatus;
use Hata\Hata;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\OutgoingSetting;
use Hata\Outbox\OutgoingEntry;
use Hata\Resources\RelationManagers\DeliveriesRelationManager;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Outbox\SealedReviewResource;

require_once __DIR__.'/../../fixtures/Outbox/helpers.php';

beforeEach(function () {
    bootOutbox();
    seedRolesAndPermissions();
    config(['hata.content.locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]], 'hata.content.default_locale' => 'en']);
});

/**
 * @param  list<string>  $permissions
 */
function templatesUser(array $permissions = ['outgoing-messages.view', 'outgoing-messages.edit']): User
{
    $user = User::factory()->withPermissions(['admin.access', ...$permissions])->create(['email' => 'me@example.com']);
    test()->actingAs($user);

    return $user;
}

function templatesList(): Testable
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'outgoing-messages']);
}

function templatePage(string $key = 'reviews.new-team'): Testable
{
    OutgoingSetting::sync();

    return Livewire::test('hata::admin.resources.edit', ['resource' => 'outgoing-messages', 'record' => OutgoingSetting::for($key)->id]);
}

it('lists the registered messages with whom they are for and where they go', function () {
    templatesUser();
    outgoingSetting(channels: [ChannelConnection::factory()->create(['name' => 'Managers'])]);
    OutgoingSetting::query()->create(['key' => 'gone.message', 'is_active' => true]);

    templatesList()
        ->assertSee('New review, for the team')->assertSee('Thanks for a review')->assertSee('Managers')
        ->assertSee(__('hata::outbox.audience.team'))->assertSee(__('hata::outbox.audience.customer'))
        ->assertDontSee('gone.message');

    expect(OutgoingSetting::query()->pluck('key')->sort()->values()->all())->toBe(['gone.message', 'reviews.new-team', 'reviews.thanks-customer'])
        ->and(OutgoingSetting::for('reviews.thanks-customer')->is_active)->toBeFalse();
});

it('says that nobody gets a team message with no active channel', function () {
    templatesUser();
    outgoingSetting(channels: [ChannelConnection::factory()->create(['is_active' => false])]);

    templatesList()->assertSee(__('hata::outbox.nobody'));
});

it('has no way to create or delete a message, a super admin included', function () {
    test()->actingAs(User::factory()->withRole('super-admin')->create());

    templatesList()->assertDontSeeHtml('header-action-create')->assertDontSeeHtml('delete');
    test()->get('/admin/outgoing-messages/create')->assertNotFound();
});

it('refuses a placeholder the message does not have, naming it', function () {
    templatesUser();

    templatePage()->set('data.texts.team.subject', 'Review {totall}')->call('save')
        ->assertHasErrors('data.texts.team.subject')->assertSee('{totall}');

    expect(OutgoingSetting::for('reviews.new-team')->texts)->toBeNull();
});

it('stores the words per language for a customer\'s message, one set for the team\'s', function () {
    templatesUser();

    templatePage()->set('data.texts.team.subject', 'Hi {author}')->call('save')->assertHasNoErrors();
    templatePage('reviews.thanks-customer')->set('data.texts.uk.subject', 'Дяка, {author}')->set('data.is_active', true)->call('save')->assertHasNoErrors();

    expect(array_filter(OutgoingSetting::for('reviews.new-team')->texts['team']))->toBe(['subject' => 'Hi {author}'])
        ->and(array_filter(OutgoingSetting::for('reviews.thanks-customer')->texts['uk']))->toBe(['subject' => 'Дяка, {author}'])
        ->and(array_filter(OutgoingSetting::for('reviews.thanks-customer')->texts['en'] ?? []))->toBe([])
        ->and(composed('reviews.new-team')->letter->subject)->toBe('Hi Olena');
});

it('shows the default words, and stores none of them unchanged', function () {
    templatesUser();

    templatePage()->assertSet('data.texts.team.subject', 'New review from {author}')->call('save')->assertHasNoErrors();

    expect(array_filter(OutgoingSetting::for('reviews.new-team')->texts['team']))->toBe([]);
});

it('ticks channels and picks a layout', function () {
    templatesUser();
    $channel = ChannelConnection::factory()->create();
    siteLayout('reviews.new-team', 'compact', '<p>compact</p>');

    templatePage()->set('data.channels', [(string) $channel->id])->set('data.layout', 'compact')->call('save')->assertHasNoErrors();

    expect(OutgoingSetting::for('reviews.new-team'))->layout->toBe('compact')
        ->and(OutgoingSetting::for('reviews.new-team')->channels()->pluck('channel_connections.id')->all())->toBe([$channel->id]);
});

it('refuses a layout and a channel that are not offered', function () {
    templatesUser();
    ChannelConnection::factory()->create();

    templatePage()->set('data.layout', '../../secrets')->set('data.channels', ['99'])->call('save')
        ->assertHasErrors(['data.layout'])->assertHasErrors(['data.channels.0']);

    expect(OutgoingSetting::for('reviews.new-team')->layout)->toBeNull();
});

it('shows channels by name and type only', function () {
    templatesUser();
    ChannelConnection::factory()->create(['name' => 'Managers', 'settings' => ['recipients' => ['secret@example.com']]]);

    templatePage()->assertSee('Managers')->assertDontSee('secret@example.com');
});

it('previews what is typed, not what is stored, in a sandboxed frame', function () {
    templatesUser(['outgoing-messages.view']);

    templatePage()->set('data.texts.team.subject', 'Typed {author}')->set('data.texts.team.short', 'Short {rating}')
        ->mountAction('preview', placement: 'header')
        ->assertSee('Typed Olena')->assertSee('Short 5')->assertSeeHtml('sandbox=""')->assertSeeHtml('srcdoc="&lt;!DOCTYPE');

    expect(OutgoingSetting::for('reviews.new-team')->texts)->toBeNull();
});

it('tests through the ticked channels, a customer\'s to who asks, and stores nothing', function () {
    Mail::fake();
    templatesUser();
    $channel = ChannelConnection::factory()->create();

    templatePage()->set('data.channels', [(string) $channel->id])->callAction('sendTest', placement: 'header')->assertNotified(toastOf('success', __('hata::outbox.test.sent')));
    Mail::assertSent(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('owner@example.com'));

    templatePage('reviews.thanks-customer')->callAction('sendTest', placement: 'header');
    Mail::assertSent(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('me@example.com'));
    Mail::assertNotSent(ChannelMail::class);

    expect(ChannelDelivery::query()->count())->toBe(0)->and(OutgoingSetting::for('reviews.new-team')->channels()->count())->toBe(0);
});

it('puts the default words back', function () {
    templatesUser();
    outgoingSetting(attributes: ['texts' => ['team' => ['subject' => 'Ours']]]);

    templatePage()->assertSet('data.texts.team.subject', 'Ours')->callAction('defaultWords', placement: 'header')
        ->assertSet('data.texts.team.subject', 'New review from {author}');

    expect(OutgoingSetting::for('reviews.new-team')->texts['team']['subject'])->toBe('Ours');
});

it('lets who may only view change and test nothing', function () {
    templatesUser(['outgoing-messages.view']);

    templatePage()->assertActionHidden('sendTest', placement: 'header')->assertActionHidden('defaultWords', placement: 'header')
        ->set('data.texts.team.subject', 'x')->call('save')->assertForbidden();
});

it('has no menu item while the site declares no message', function () {
    templatesUser();
    test()->get('/admin')->assertSee(__('hata::navigation.outgoing_messages'));

    Hata::outbox()->remove('reviews.new-team')->remove('reviews.thanks-customer');

    test()->get('/admin')->assertDontSee(__('hata::navigation.outgoing_messages'));
});

it('says in the preview that a broken layout gave way to the package\'s', function () {
    siteLayout('reviews.new-team', 'compact', '{{ $nothing->here }}');
    templatesUser();

    templatePage()->set('data.layout', 'compact')->mountAction('preview', placement: 'header')
        ->assertSee(__('hata::outbox.preview.fell_back'));
    templatePage()->mountAction('preview', placement: 'header')->assertDontSee(__('hata::outbox.preview.fell_back'));
});

it('counts the templates of a channel before it is deleted', function () {
    test()->actingAs(User::factory()->withRole('super-admin')->create());
    $channel = ChannelConnection::factory()->create();
    outgoingSetting(channels: [$channel]);

    Livewire::test('hata::admin.resources.index', ['resource' => 'channels'])->mountAction('delete', record: $channel)
        ->assertSee(trans_choice('hata::inbox.channels.delete_templates', 1))
        ->assertDontSee(__('hata::inbox.channels.delete_unused'));
});

it('keeps a message with a permission of its own from who lacks it', function () {
    templatesUser();
    Hata::outbox()->modify('reviews.new-team', fn (OutgoingEntry $entry) => $entry->with(permission: 'users.delete'));

    templatesList()->assertDontSee('New review')->assertSee(__('hata::outbox.audience.customer'));
    templatePage()->assertStatus(404);
});

it('lists the messages by their group and then their order', function () {
    templatesUser();
    Hata::outbox()->modify('reviews.thanks-customer', fn (OutgoingEntry $entry) => $entry->with(order: 1));

    templatesList()->assertSeeInOrder([Hata::outbox()->message('reviews.thanks-customer')->label(), Hata::outbox()->message('reviews.new-team')->label()]);
});

it('shows where a record\'s messages went, under it, with "Send again"', function () {
    Mail::fake();
    test()->actingAs(User::factory()->withRole('super-admin')->create());
    Hata::resources()->register(new ReviewResource);
    outgoingSetting('reviews.thanks-customer', ['is_active' => true]);
    $review = review();
    Hata::outbox()->send(ThanksCustomer::class, $review);

    Livewire::test(DeliveriesRelationManager::class, ['ownerResource' => 'reviews', 'ownerKey' => $review->id])
        ->assertSee('olena@example.com')->assertSee(__('hata::inbox.deliveries.customer'));
});

it('says of a record that was sent nowhere nothing about a form', function () {
    test()->actingAs(User::factory()->withRole('super-admin')->create());
    Hata::resources()->register(new ReviewResource);

    Livewire::test(DeliveriesRelationManager::class, ['ownerResource' => 'reviews', 'ownerKey' => review()->id])
        ->assertSee(__('hata::inbox.deliveries.empty.record'))->assertDontSee(__('hata::inbox.deliveries.empty.text'));
});

it('offers "Send again" on a read-only record by the permission it names', function () {
    Mail::fake();
    Hata::resources()->register(new SealedReviewResource);
    outgoingSetting('reviews.thanks-customer', ['is_active' => true]);
    $review = review();
    Hata::outbox()->send(ThanksCustomer::class, $review);
    $delivery = ChannelDelivery::query()->sole();
    $delivery->forceFill(['status' => DeliveryStatus::Failed, 'sent_at' => null])->save();
    $manager = fn () => Livewire::test(DeliveriesRelationManager::class, ['ownerResource' => 'reviews', 'ownerKey' => $review->id]);

    templatesUser(['reviews.view']);
    $manager()->assertActionHidden('sendAgain', record: $delivery)->callAction('sendAgain', record: $delivery);
    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Failed);

    test()->actingAs(User::factory()->withPermissions(['admin.access', 'reviews.view', 'users.delete'])->create(['email' => 'sender@example.com']));
    $manager()->assertSee(__('hata::inbox.deliveries.send_again'))->callAction('sendAgain', record: $delivery);
    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Sent);
});
