<?php

use App\Models\User;
use Hata\Hata;
use Hata\Inbox\DeliveryFailed;
use Hata\Models\InboxChannel;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Resources\RelationManagers\ChannelsRelationManager;
use Hata\Resources\RelationManagers\MessagesRelationManager;
use Hata\Testing\AssertsListQueries;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\Inbox\RecordingChannel;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    RecordingChannel::reset();
    Hata::channels()->add(RecordingChannel::class);
    config(['hata.forms.allow_private_webhooks' => true]);
});

function formsUser(array $permissions = ['forms.view', 'forms.create', 'forms.edit', 'forms.delete']): User
{
    $user = User::factory()->withPermissions(['admin.access', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

function newFormPage(): Testable
{
    return Livewire::test('hata::admin.resources.create', ['resource' => 'forms']);
}

function formPage(InboxForm $form): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'forms', 'record' => $form->id]);
}

function channelsOf(InboxForm $form): Testable
{
    return Livewire::test(ChannelsRelationManager::class, ['ownerResource' => 'forms', 'ownerKey' => $form->id]);
}

/**
 * Settings nobody can read any more: `APP_KEY` was changed.
 */
function unreadable(InboxChannel $channel): InboxChannel
{
    DB::table('inbox_channels')->where('id', $channel->id)->update(['settings' => 'not encrypted']);

    return $channel->refresh();
}

describe('forms', function () {
    it('needs forms.view, which the admin has and the editor has not', function () {
        $this->actingAs(User::factory()->withRole('editor')->create())->get('/admin/forms')->assertForbidden();
        $this->actingAs(User::factory()->withRole('admin')->create())->get('/admin/forms')->assertOk()->assertSee(__('hata::inbox.forms.empty.heading'));
        formsUser(['forms.view']);
        $this->get('/admin/forms/create')->assertForbidden();
    });

    it('gives an existing site\'s admin role the new permissions with the usual sync', function () {
        Permission::query()->where('name', 'like', 'form%')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $admin = User::factory()->withRole('admin')->create();
        expect($admin->can('forms.view'))->toBeFalse();

        seedRolesAndPermissionsThroughSeeder();

        expect($admin->fresh()->can('forms.edit'))->toBeTrue()->and($admin->fresh()->can('form-messages.view'))->toBeTrue()
            ->and(User::factory()->withRole('editor')->create()->can('form-messages.view'))->toBeFalse();
    });

    it('creates one, with an address of its own', function () {
        formsUser();
        newFormPage()
            ->assertSet('data.rate_limit', 5)
            ->set('data.name', 'Contact')
            ->set('data.key', 'contact')
            ->set('data.redirect_url', '/thanks')
            ->set('data.allowed_domains', "https://www.Example.com/page\nshop.example:8080\nexample.com")
            ->call('save')->assertHasNoErrors()
            ->assertRedirect(route('admin.forms.edit', ['record' => InboxForm::query()->sole(), 'relation' => '']));

        $form = InboxForm::query()->sole();
        expect($form->only(['name', 'key', 'redirect_url', 'allowed_domains', 'rate_limit', 'is_active', 'notifies']))->toBe([
            'name' => 'Contact', 'key' => 'contact', 'redirect_url' => '/thanks', 'allowed_domains' => ['example.com', 'shop.example'], 'rate_limit' => 5, 'is_active' => true, 'notifies' => true,
        ])->and($form->code)->toMatch(InboxForm::CODE_PATTERN);

        formPage($form)->assertSet('data.allowed_domains', "example.com\nshop.example")->set('data.allowed_domains', '')->set('data.key', '')->call('save')->assertHasNoErrors();
        expect($form->refresh()->allowed_domains)->toBeNull()->and($form->key)->toBeNull();
    });

    it('refuses what cannot be right', function (string $field, mixed $value) {
        InboxForm::factory()->create(['key' => 'taken']);
        formsUser();

        newFormPage()->set('data.name', 'Contact')->set("data.{$field}", $value)->call('save')->assertHasErrors("data.{$field}");
        expect(InboxForm::query()->count())->toBe(1);
    })->with([
        ['name', ''], ['key', 'taken'], ['key', 'Not A Key'], ['key', str_repeat('a', 65)],
        ['rate_limit', 0], ['rate_limit', ''], ['rate_limit', 70000], ['rate_limit', 1.5],
        ['redirect_url', 'javascript:alert(1)'], ['redirect_url', '//evil.example'], ['redirect_url', '/\\evil.example'], ['redirect_url', 'thanks'], ['redirect_url', 'mailto:a@example.com'],
        ['allowed_domains', "example.com\nnot a domain"], ['allowed_domains', '*.example.com'],
    ]);

    it('lists its address, new and all messages with a fixed number of queries', function () {
        formsUser();
        $form = InboxForm::factory()->create(['name' => 'Contact']);
        InboxMessage::factory()->count(2)->for($form, 'form')->create();
        InboxMessage::factory()->for($form, 'form')->create(['status' => 'read']);

        $list = Livewire::test('hata::admin.resources.index', ['resource' => 'forms'])->assertSee('Contact')->assertSee($form->url());
        expect($list->instance()->records->first()->only(['messages_count', 'new_messages_count']))->toBe(['messages_count' => 3, 'new_messages_count' => 2]);

        $this->assertListQueriesStable(fn (int $count) => InboxForm::factory()->count($count)->create(), fn () => $this->get('/admin/forms')->assertOk());
    });

    it('opens on its own messages, for who may view them', function () {
        $form = InboxForm::factory()->create();
        InboxMessage::factory()->for($form, 'form')->create(['data' => ['name' => 'Olena']]);
        InboxMessage::factory()->for($form, 'form')->create(['status' => 'spam', 'data' => ['name' => 'Robot']]);
        InboxMessage::factory()->create(['data' => ['name' => 'Stranger']]);

        formsUser();
        formPage($form)->assertSet('relation', 'channels');

        formsUser(['forms.view', 'forms.edit', 'form-messages.view']);
        $this->get("/admin/forms/{$form->id}/edit")->assertSeeHtml('data-test="relation-manager-loading-messages"');
        $this->get("/admin/forms/{$form->id}/edit?relation=")->assertDontSeeHtml('data-test="relation-manager-loading-messages"');
        formPage($form)->assertSet('relation', 'messages')->assertSeeHtmlInOrder(['relation-tab-messages', 'relation-tab-channels', 'relation-tab-form']);
        Livewire::test(MessagesRelationManager::class, ['ownerResource' => 'forms', 'ownerKey' => $form->id])
            ->assertSee('Olena')->assertDontSee('Stranger')->assertDontSee('Robot')
            ->set('activeTab', 'spam')->assertSee('Robot')->assertDontSee('Olena');
    });

    it('gives an example to copy, with the trap in it', function () {
        formsUser();
        $form = InboxForm::factory()->create();

        formPage($form)->assertSee('action="'.$form->url().'"')->assertSee('name="_gotcha"');
        newFormPage()->assertDontSee('_gotcha')->assertDontSee(__('hata::inbox.forms.address_hint'))->assertDontSee(__('hata::inbox.forms.example_hint'));
    });

    it('says how many messages go with it, and needs the right to delete them', function () {
        $form = InboxForm::factory()->create();
        InboxMessage::factory()->count(3)->for($form, 'form')->create();

        formsUser();
        formPage($form)->mountAction('delete', placement: 'header')->assertSee(__('hata::inbox.forms.delete_denied'));
        formPage($form)->mountAction('delete', placement: 'header')->call('callMountedAction')->assertForbidden();
        expect($form->fresh())->not->toBeNull();

        formsUser(['forms.view', 'forms.delete', 'form-messages.delete']);
        formPage($form)->mountAction('delete', placement: 'header')->assertSee(trans_choice('hata::inbox.forms.delete_with_messages', 3))->callMountedAction();
        expect($form->fresh())->toBeNull()->and(InboxMessage::query()->count())->toBe(0);
    });
});

describe('channels', function () {
    it('has an action for each registered type', function () {
        formsUser();
        $form = InboxForm::factory()->create();

        channelsOf($form)
            ->assertSee([__('hata::inbox.channels.empty.heading'), __('hata::inbox.channels.email.add'), __('hata::inbox.channels.webhook.add'), 'Recording'])
            ->assertActionExists('addEmail', placement: 'header')->assertActionExists('addWebhook', placement: 'header')->assertActionExists('addRecording', placement: 'header');
    });

    it('adds one', function () {
        formsUser();
        $form = InboxForm::factory()->create();

        channelsOf($form)->mountAction('addEmail', placement: 'header')->callMountedAction()->assertHasActionErrors(['recipients']);
        channelsOf($form)->callAction('addEmail', ['recipients' => "a@example.com\nb@example.com"], placement: 'header')->assertHasNoActionErrors()->assertSee('a@example.com, b@example.com');

        $channel = $form->channels()->sole();
        expect($channel->type)->toBe('email')->and($channel->is_active)->toBeTrue()->and($channel->readSettings())->toBe(['recipients' => ['a@example.com', 'b@example.com']]);
    });

    it('never sends a stored secret to the browser and keeps it when the field stays empty', function () {
        formsUser();
        $form = InboxForm::factory()->create();
        $channel = InboxChannel::factory()->for($form, 'form')->create(['type' => 'webhook', 'settings' => ['url' => 'http://127.0.0.1/a', 'authorization' => 'bearer', 'token' => 'top-secret', 'secret' => 'sign-secret', 'extra' => 'kept']]);

        $manager = channelsOf($form)->mountAction('edit', record: $channel)->assertActionDataSet(['url' => 'http://127.0.0.1/a', 'token' => '', 'secret' => '']);
        expect($manager->html().json_encode($manager->snapshot))->not->toContain('top-secret')->not->toContain('sign-secret');
        expect(formPage($form)->html())->not->toContain('top-secret');

        $manager->setActionData(['url' => 'http://127.0.0.1/b', 'secret' => 'new-secret', 'channel_is_active' => false])->callMountedAction()->assertHasNoActionErrors();
        expect($channel->refresh()->readSettings())->toMatchArray(['url' => 'http://127.0.0.1/b', 'token' => 'top-secret', 'secret' => 'new-secret', 'extra' => 'kept'])
            ->and($channel->is_active)->toBeFalse()
            ->and($manager->html().json_encode($manager->snapshot))->not->toContain('new-secret');
    });

    it('stays usable when the settings cannot be read', function () {
        formsUser();
        $form = InboxForm::factory()->create();
        $channel = unreadable(InboxChannel::factory()->for($form, 'form')->create(['type' => 'webhook']));

        $this->get("/admin/forms/{$form->id}/edit")->assertOk();
        channelsOf($form)->assertSee(__('hata::inbox.channels.unreadable'))
            ->mountAction('edit', record: $channel)->assertSee(__('hata::inbox.channels.unreadable_help'))
            ->setActionData(['url' => 'http://127.0.0.1/a', 'token' => 'again'])->callMountedAction()->assertHasNoActionErrors();
        expect($channel->refresh()->readSettings())->toMatchArray(['url' => 'http://127.0.0.1/a', 'token' => 'again']);

        channelsOf($form)->callAction('delete', record: unreadable($channel));
        expect($form->channels()->count())->toBe(0);
    });

    it('shows a type nobody registers any more, to be deleted only', function () {
        formsUser();
        $form = InboxForm::factory()->create();
        $channel = InboxChannel::factory()->for($form, 'form')->create(['type' => 'gone', 'settings' => ['a' => 'b']]);

        channelsOf($form)->assertSee('gone')->assertActionHidden('edit', record: $channel)->assertActionHidden('sendTest', record: $channel)->assertActionVisible('delete', record: $channel);
    });

    it('sends a test and says how it went, without secrets', function () {
        formsUser();
        $form = InboxForm::factory()->create();
        $channel = InboxChannel::factory()->for($form, 'form')->create(['type' => 'recording', 'settings' => ['room' => 'one']]);

        channelsOf($form)->callAction('sendTest', record: $channel)->assertNotified(__('hata::inbox.channels.test_sent'));
        expect(RecordingChannel::$sent)->toHaveCount(1);

        RecordingChannel::$onSend = fn () => throw new RuntimeException('top-secret');
        channelsOf($form)->callAction('sendTest', record: $channel)->assertNotified(toastOf('danger', __('hata::inbox.channels.test_failed')));

        RecordingChannel::$onSend = fn () => throw new DeliveryFailed('hata::inbox.errors.unreachable');
        channelsOf($form)->callAction('sendTest', record: $channel)->assertDontSee('top-secret');
        expect(InboxMessage::query()->count())->toBe(0);
    });

    it('refuses each forged action without forms.edit', function () {
        formsUser(['forms.view']);
        $form = InboxForm::factory()->create();
        $channel = InboxChannel::factory()->for($form, 'form')->create(['type' => 'recording', 'settings' => ['room' => 'one']]);

        channelsOf($form)->mountAction('addEmail', placement: 'header')->assertForbidden();

        foreach (['edit', 'sendTest', 'delete'] as $action) {
            channelsOf($form)->mountAction($action, record: $channel)->assertForbidden();
        }

        expect(RecordingChannel::$sent)->toBe([])->and($form->channels()->count())->toBe(1);
    });

    it('is closed to who may only read messages, and never reaches another form\'s channel', function () {
        $form = InboxForm::factory()->create();
        $other = InboxChannel::factory()->create();
        formsUser(['form-messages.view', 'form-messages.edit', 'form-messages.delete']);
        channelsOf($form)->assertForbidden();

        formsUser();
        channelsOf($form)->mountAction('edit', record: $other)->assertActionNotMounted();
    });
});
