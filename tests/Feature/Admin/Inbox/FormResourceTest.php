<?php

use App\Models\User;
use Hata\Models\ChannelConnection;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Resources\RelationManagers\MessagesRelationManager;
use Hata\Testing\AssertsListQueries;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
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
            ->assertSet('data.own_site_only', true)
            ->set('data.own_site_only', false)
            ->set('data.allowed_domains', "https://www.Example.com/page\nshop.example:8080\nexample.com")
            ->call('save')->assertHasNoErrors()
            ->assertRedirect(route('admin.forms.edit', ['record' => InboxForm::query()->sole(), 'relation' => '']));

        $form = InboxForm::query()->sole();
        expect($form->only(['name', 'key', 'redirect_url', 'own_site_only', 'allowed_domains', 'rate_limit', 'is_active', 'notifies']))->toBe([
            'name' => 'Contact', 'key' => 'contact', 'redirect_url' => '/thanks', 'own_site_only' => false, 'allowed_domains' => ['example.com', 'shop.example'], 'rate_limit' => 5, 'is_active' => true, 'notifies' => true,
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
        formPage($form)->assertDontSeeHtml('relation-tab-messages');

        formsUser(['forms.view', 'forms.edit', 'form-messages.view']);
        $this->get("/admin/forms/{$form->id}/edit")->assertSeeHtml('data-test="relation-manager-loading-messages"');
        $this->get("/admin/forms/{$form->id}/edit?relation=")->assertDontSeeHtml('data-test="relation-manager-loading-messages"');
        formPage($form)->assertSet('relation', 'messages')->assertSeeHtmlInOrder(['relation-tab-messages', 'relation-tab-form']);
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

describe('its channels', function () {
    it('picks them when it is new and later, by name and type alone', function () {
        [$telegram, $email] = [ChannelConnection::factory()->create(['name' => 'Managers', 'type' => 'telegram', 'settings' => ['token' => 'TOPSECRET', 'chat_id' => '-100777']]), ChannelConnection::factory()->create(['name' => 'Owner', 'is_active' => false])];
        formsUser();

        newFormPage()->assertSee(['Managers', 'Telegram', 'Owner', __('hata::inbox.forms.channel_off')])
            ->set('data.name', 'Contact')->set('data.channels', [(string) $telegram->id])->call('save')->assertHasNoErrors();
        $form = InboxForm::query()->sole();
        expect($form->channels()->pluck('name')->all())->toBe(['Managers']);

        $page = formPage($form)->assertSet('data.channels', [(string) $telegram->id]);
        expect($page->html().json_encode($page->snapshot))->not->toContain('TOPSECRET')->not->toContain('-100777')->not->toContain('owner@example.com');

        $page->set('data.channels', [(string) $email->id])->call('save')->assertHasNoErrors();
        expect($form->channels()->pluck('name')->all())->toBe(['Owner']);
        formPage($form)->set('data.channels', ['999'])->call('save')->assertHasErrors();
    });

    it('stays usable when a channel\'s settings cannot be read', function () {
        $channel = ChannelConnection::factory()->create(['name' => 'Managers']);
        DB::table('channel_connections')->update(['settings' => 'not encrypted']);
        formsUser();

        newFormPage()->assertSee('Managers')->set('data.name', 'Contact')->set('data.channels', [(string) $channel->id])->call('save')->assertHasNoErrors();
    });

    it('links to their page for who may open it', function () {
        formsUser();
        newFormPage()->assertSee(__('hata::inbox.channels.empty.text'))->assertDontSeeHtml('form-channels-link');

        formsUser(['forms.view', 'forms.create', 'channels.view']);
        ChannelConnection::factory()->create();
        newFormPage()->assertDontSee(__('hata::inbox.channels.empty.text'))->assertSeeHtml('form-channels-link');
    });
});
