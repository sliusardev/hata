<?php

use App\Models\User;
use Hata\Actions\Action;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\SaveRecord;
use Hata\Contracts\HataUser;
use Hata\Http\Middleware\AuthorizeResourcePage;
use Hata\Notifications\Notification;
use Hata\Resources\Resources;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Office;
use Tests\Fixtures\Resources\OfficeResource;

beforeEach(function () {
    seedRolesAndPermissions();
    OfficeResource::$notice = false;
    OfficeResource::$headerActions = [];
});

function actingAsOfficeViewer(): User
{
    $user = User::factory()->withPermissions(['admin.access', 'offices.view'])->create();
    test()->actingAs($user);

    return $user;
}

function actingAsOfficeSuperAdmin(): User
{
    $user = User::factory()->withRole('super-admin')->create();
    test()->actingAs($user);

    return $user;
}

function officeList(array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => 'offices']);
}

function officeForm(int $id): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'offices', 'record' => $id]);
}

it('registers only the view permission of a read-only resource', function () {
    expect(app(Resources::class)->get('offices')->readOnly())->toBeTrue()
        ->and(app(Resources::class)->get('machines')->readOnly())->toBeFalse()
        ->and(app(PermissionRegistry::class)->groups()['offices'])->toBe(['offices.view']);
});

it('reads its rows from its own connection, whatever the default one is', function () {
    expect(Office::query()->getConnection()->getName())->toBe(Office::CONNECTION)
        ->and(Office::query()->orderBy('id')->pluck('city')->all())->toBe(['Lviv', 'Kyiv', 'Odesa', 'Kyiv'])
        ->and(DB::connection()->getSchemaBuilder()->hasTable('offices'))->toBeFalse();
});

it('lists the rows of the file, sorts them by city and narrows them with a select filter', function () {
    actingAsOfficeViewer();

    officeList()
        ->assertOk()
        ->assertSee('Offices')
        ->assertSee('12 Market Square')
        ->assertSee('40 Harbour Lane')
        ->assertDontSeeHtml('data-test="list-search"');

    officeList()
        ->call('sortBy', 'city')
        ->assertSeeInOrder(['5 River Street', '18 Hill Road', '12 Market Square', '40 Harbour Lane']);

    officeList()
        ->set('filters.city', 'Kyiv')
        ->assertSee('5 River Street')
        ->assertSee('18 Hill Road')
        ->assertDontSee('12 Market Square')
        ->assertDontSee('40 Harbour Lane');
});

it('offers no Add, no checkbox column and no Delete, even to a super-admin, and reads View on the row', function () {
    actingAsOfficeSuperAdmin();

    officeList()
        ->assertDontSeeHtml('data-test="header-action-create"')
        ->assertDontSeeHtml('data-test="select-all"')
        ->assertDontSeeHtml('data-test="select-record-1"')
        ->assertDontSeeHtml('data-test="bulk-bar"')
        ->assertDontSeeHtml('data-test="row-action-delete-')
        ->assertSeeHtml('data-test="row-action-edit-1"')
        ->assertSeeHtml('href="'.route('admin.resources.edit', ['resource' => 'offices', 'record' => 1]).'"')
        ->assertSee(__('hata::resources.actions.view'));
});

it('opens the form with every input disabled and no Save, even for a super-admin', function () {
    actingAsOfficeSuperAdmin();

    $this->get(route('admin.resources.edit', ['resource' => 'offices', 'record' => 1]))->assertOk()->assertSee('12 Market Square');

    officeForm(1)
        ->assertSet('data.city', 'Lviv')
        ->assertSeeHtml('data-readonly="true"')
        ->assertSeeHtml('data-test="read-only-callout"')
        ->assertDontSeeHtml('data-test="save-record"')
        ->assertDontSeeHtml('data-test="save-bar"')
        ->assertDontSeeHtml('data-test="delete-record"');

    preg_match('/<form\b.*<\/form>/s', officeForm(1)->html(), $form);
    preg_match_all('/<(input|textarea|select|button)\b[^>]*>/', $form[0] ?? '', $controls);
    // The header's page width toggle changes no data, so it stays enabled.
    $controls = array_values(array_filter($controls[0], fn (string $tag): bool => ! str_contains($tag, 'type="hidden"') && ! str_contains($tag, 'data-content-width-toggle')));

    expect($controls)->toHaveCount(3)
        ->each(fn ($control) => $control->toMatch('/\sdisabled(=|\s|>)/'));
});

it('refuses a forged save, save-and-go and delete with 403, even for a super-admin', function () {
    actingAsOfficeSuperAdmin();

    officeForm(1)->set('data.city', 'Rivne')->call('save')->assertForbidden();
    officeForm(1)->set('data.city', 'Rivne')->call('saveAndGo', '/admin')->assertForbidden();
    officeForm(1)->mountAction('delete')->assertForbidden();
    officeForm(1)->callAction('delete')->assertForbidden();

    officeList()->callAction('delete', record: 1)->assertForbidden();
    officeList()->mountAction('delete', record: 1)->assertForbidden();
    officeList()->callAction('delete', record: 1)->assertForbidden();
    // the browser reaches a bulk delete only through the action runner: the method itself is not callable
    expect(fn () => officeList()->set('selected', ['1'])->call('deleteSelected'))->toThrow(MethodNotFoundException::class);
    // The bulk Delete allows nothing here, so a forged bulk call is refused.
    officeList()->set('selected', ['1'])->mountAction('delete', placement: 'bulk')->assertForbidden();
    officeList()->set('selected', ['1'])->callAction('delete', placement: 'bulk')->assertForbidden();

    expect(Office::query()->count())->toBe(4)
        ->and(Office::query()->find(1)?->city)->toBe('Lviv');
});

it('refuses writes in SaveRecord and DeleteRecord themselves, whatever the user may do', function () {
    $user = actingAsOfficeSuperAdmin();
    $resource = app(Resources::class)->get('offices');
    $office = Office::query()->findOrFail(1);

    expect(fn () => app(SaveRecord::class)->handle($user, $resource, $office, ['city' => 'Rivne']))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveRecord::class)->handle($user, $resource, null, ['city' => 'Rivne', 'address' => 'x', 'phone' => 'y']))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteRecord::class)->handle($user, $resource, $office))->toThrow(AuthorizationException::class)
        ->and(Office::query()->count())->toBe(4)
        ->and(Office::query()->find(1)?->city)->toBe('Lviv');
});

it('keeps the delete row action registered for a read-only resource, and lets it allow nothing', function () {
    actingAsOfficeSuperAdmin();
    $list = officeList();
    $office = Office::query()->findOrFail(1);

    expect($list->instance()->actionsIn('record', $list->instance()->listActionContext('record'))->find('delete'))->not->toBeNull();
    $list->assertActionHidden('delete', record: $office)
        ->assertActionVisible('edit', record: $office);
    expect($list->instance()->actionsIn('record', $list->instance()->listActionContext('record'))->find('edit')?->getLabel())->toBe(__('hata::actions.view'));
});

it('answers 403 on the create page, even for a super-admin', function () {
    actingAsOfficeSuperAdmin();

    $this->get(route('admin.resources.create', ['resource' => 'offices']))->assertForbidden();
});

it('still labels the row action Edit on a resource that is not read-only', function () {
    actingAsOfficeSuperAdmin();
    $list = Livewire::test('hata::admin.resources.index', ['resource' => 'machines']);

    expect($list->instance()->actionsIn('record', $list->instance()->listActionContext('record'))->find('edit')?->getLabel())->toBe(__('hata::actions.edit'));
});

it('answers 403 on a replaced create page of a read-only resource, even for a super-admin', function () {
    Route::middleware(['web', 'auth', AuthorizeResourcePage::class.':create'])
        ->get('/read-only-offices/create', fn (): string => 'the site\'s create page')
        ->defaults('resource', 'offices');

    actingAsOfficeSuperAdmin();

    $this->get('/read-only-offices/create')->assertForbidden();
});

it('holds a read-only resource to view even when its can() allows everything', function () {
    $user = actingAsOfficeViewer();
    $resource = new class extends OfficeResource
    {
        public function can(string $action, HataUser $user, ?Model $record = null): bool
        {
            return true;
        }
    };

    expect($resource->allows('view', $user))->toBeTrue()
        ->and($resource->allows('create', $user))->toBeFalse()
        ->and($resource->allows('edit', $user))->toBeFalse()
        ->and($resource->allows('delete', $user))->toBeFalse();
});

it('lets a resource change the line over a read-only form, or remove it', function () {
    actingAsOfficeViewer();

    OfficeResource::$notice = 'Offices come from the head office.';
    officeForm(1)->assertSeeHtml('data-test="read-only-callout"')->assertSee('Offices come from the head office.');

    OfficeResource::$notice = null;
    officeForm(1)->assertDontSeeHtml('data-test="read-only-callout"');
});

it('says a button went stale instead of refusing it, when the action names that', function (bool $dialog) {
    actingAsOfficeViewer();
    $open = true;
    $ran = 0;
    $action = Action::make('close')->visible(function () use (&$open): bool {
        return $open;
    })->staleNotificationTitle('Changed meanwhile')->action(function () use (&$ran): void {
        $ran++;
    });
    OfficeResource::$headerActions = [$dialog ? $action->requiresConfirmation() : $action];

    $page = officeForm(1);
    $dialog && $page->mountAction('close');
    $open = false;
    $dialog ? $page->callMountedAction() : $page->callAction('close');

    $page->assertOk()->assertActionNotMounted();
    Notification::assertNotified('Changed meanwhile');
    expect($ran)->toBe(0);
})->with(['a plain button' => false, 'a dialog open already' => true]);

it('still refuses a hidden action without that name, and one the user may not take', function (Closure $action) {
    actingAsOfficeViewer();
    OfficeResource::$headerActions = [$action()];

    officeForm(1)->callAction('close')->assertForbidden();
})->with([
    'no name' => [fn () => Action::make('close')->visible(false)->action(fn () => null)],
    'not allowed' => [fn () => Action::make('close')->visible(false)->authorize(fn (): bool => false)->staleNotificationTitle('Changed meanwhile')->action(fn () => null)],
]);
