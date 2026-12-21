<?php

use App\Models\User;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Notifications\Notification;
use Hata\Pages\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\MediaUsingModel;
use Tests\Fixtures\Pages\CompanyPage;
use Tests\Fixtures\Pages\OwnViewFormPage;
use Tests\Fixtures\Pages\ReportsPage;

require_once __DIR__.'/../../fixtures/MediaUsingModel.php';

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * @param  list<string>  $permissions
 */
function actingAsCompanyUser(array $permissions = ['company.view']): User
{
    $user = User::factory()->withPermissions(['admin.access', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * A page with a form and no save(), for the refusal.
 */
class PageFormTestNoSavePage extends Page
{
    public function key(): string
    {
        return 'company';
    }

    public function form(): array
    {
        return [TextInput::make('name')];
    }
}

it('draws the form in cards with the side column and Save', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->assertOk()
        ->assertSeeHtml('id="page-form"')
        ->assertSeeHtml('wire:submit="save"')
        ->assertSeeHtml('data-test="form-side"')
        ->assertSeeHtml('data-test="field-logo_id"')
        ->assertSeeHtml('data-test="save-bar"')
        ->assertSeeHtml('data-test="save-page"')
        ->assertSeeHtml('form="page-form"')
        ->assertSeeHtml('adminForm(')
        ->assertSee(__('hata_pages.company.fields.name'))
        ->assertSee('A note');
});

it('fills the defaults when mount fills nothing', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->assertSet('data.name', '')
        ->assertSet('data.offices', [])
        ->assertSet('data.photos', [])
        ->assertNotSet('data.note', 'A note');
});

it('fills stored values from an array and from a model', function () {
    actingAsCompanyUser();
    session(['company' => ['name' => 'Acme', 'staff' => 12]]);

    $page = Livewire::test(CompanyPage::class)
        ->assertSet('data.name', 'Acme')
        ->assertSet('data.legal_form', '');

    $model = new class extends Model
    {
        protected $casts = ['founded_on' => 'date'];
    };
    $model->setRawAttributes(['name' => 'Waiz', 'founded_on' => '2019-04-02 00:00:00']);

    $page->instance()->form->fill($model);

    expect($page->instance()->data['name'])->toBe('Waiz')
        ->and($page->instance()->data['founded_on'])->toBe('2019-04-02');
});

it('returns the validated and cleaned state', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->set('data.name', 'Acme')
        ->set('data.staff', '12')
        ->set('data.about', '<p>x</p><script>y</script>')
        ->set('data.offices', [['city' => 'Kyiv']])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('stored', [
            'name' => 'Acme',
            'legal_form' => null,
            'staff' => 12,
            'founded_on' => null,
            'about' => '<p>x</p>',
            'logo_id' => null,
            'photos' => [],
            'offices' => [['city' => 'Kyiv']],
        ]);
});

it('ignores what the form does not declare', function () {
    actingAsCompanyUser();

    $page = Livewire::test(CompanyPage::class)
        ->set('data.name', 'Acme')
        ->set('data.forged', 'x')
        ->set('data.note', 'forged')
        ->set('data.offices', [['city' => 'Kyiv', 'secret' => 'x']])
        ->call('save')
        ->assertHasNoErrors();

    expect($page->get('stored'))->not->toHaveKey('forged')
        ->not->toHaveKey('note')
        ->and($page->get('stored')['offices'])->toBe([['city' => 'Kyiv']]);
});

it('shows errors under the fields and stores nothing', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->call('save')
        ->assertHasErrors(['data.name' => 'required'])
        ->assertSet('stored', null)
        ->assertDispatched('record-form-invalid')
        ->assertNotDispatched('record-saved')
        ->assertSeeHtml('data-flux-error');
});

it('clears an earlier error once the value is fixed', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->call('save')
        ->assertHasErrors(['data.name'])
        ->set('data.name', 'Acme')
        ->call('save')
        ->assertHasNoErrors();
});

it('tells the browser the form was saved', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->set('data.name', 'Acme')
        ->call('save')
        ->assertDispatched('record-saved', title: null);
});

it('does not when save added an error', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->set('failAfterState', true)
        ->set('data.name', 'Acme')
        ->call('save')
        ->assertHasErrors(['data.name'])
        ->assertNotDispatched('record-saved');
});

it('saves and tells the browser to go to a page of this site', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->set('data.name', 'Acme')
        ->call('saveAndGo', url('/admin'))
        ->assertSet('finished', true)
        ->assertSet('stored.name', 'Acme')
        ->assertDispatched('form-leave', url: url('/admin'))
        ->assertNoRedirect()
        ->assertNotDispatched('record-saved');
});

it('sends the page\'s own address when it is given another site\'s', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->set('data.name', 'Acme')
        ->call('saveAndGo', 'https://evil.test/x')
        ->assertDispatched('form-leave', url: route('admin.pages.company'))
        ->assertNoRedirect();

    Livewire::test(CompanyPage::class)
        ->set('data.name', 'Acme')
        ->call('saveAndGo', '//evil.test/x')
        ->assertDispatched('form-leave', url: route('admin.pages.company'));
});

it('does not go off the site through an address a browser would rewrite', function (string $url) {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->set('data.name', 'Acme')
        ->call('saveAndGo', $url)
        ->assertDispatched('form-leave', url: route('admin.pages.company'));
})->with([
    'a tab' => ["/\t/evil.test/x"],
    'a line break' => ["/\n/evil.test/x"],
    'a carriage return' => ["/\r/evil.test/x"],
    'a backslash' => ['/\\evil.test/x'],
    'a backslash later' => ['/admin/..\\..\\/evil.test'],
]);

it('shows the toast of the page\'s save on the page, once, and puts nothing in the session', function () {
    actingAsCompanyUser();

    $component = Livewire::test(CompanyPage::class)
        ->set('data.name', 'Acme')
        ->set('toastHeading', 'Company saved')
        ->call('saveAndGo', url('/admin'))
        ->assertNotified();

    $toasts = collect($component->effects['dispatches'] ?? [])->where('name', Notification::EVENT);

    expect($toasts)->toHaveCount(1)
        ->and(data_get($toasts->first(), 'params.notifications'))->toHaveCount(1)
        ->and(data_get($toasts->first(), 'params.notifications.0.title'))->toBe('Company saved')
        ->and(data_get($toasts->first(), 'params.notifications.0.body'))->toBe(__('hata::forms.saved'))
        ->and(session()->has(Notification::SESSION_KEY))->toBeFalse();
});

it('leaves it to a save that redirects on its own', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->set('data.name', 'Acme')
        ->set('redirectAfterSave', true)
        ->call('saveAndGo', url('/admin/media'))
        ->assertRedirect(url('/admin'))
        ->assertNotDispatched('form-leave');
});

it('does not tell the browser again on a later request', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->set('data.name', 'Acme')
        ->call('save')
        ->assertDispatched('record-saved', title: null)
        ->call('$refresh')
        ->assertNotDispatched('record-saved');
});

it('stays when the save fails', function () {
    actingAsCompanyUser();

    Livewire::test(CompanyPage::class)
        ->call('saveAndGo', url('/admin'))
        ->assertHasErrors(['data.name'])
        ->assertSet('finished', false)
        ->assertNotDispatched('form-leave')
        ->assertNoRedirect();

    Livewire::test(CompanyPage::class)
        ->set('failAfterState', true)
        ->set('data.name', 'Acme')
        ->call('saveAndGo', url('/admin'))
        ->assertNotDispatched('form-leave')
        ->assertNoRedirect();
});

it('refuses a page with a form and no save method', function () {
    actingAsCompanyUser();

    try {
        Livewire::test(PageFormTestNoSavePage::class);
        $thrown = null;
    } catch (Throwable $exception) {
        // Livewire's test mounts the page inside a view, which wraps what the mount throws.
        $thrown = $exception instanceof LogicException ? $exception : $exception->getPrevious();
    }

    expect($thrown)->toBeInstanceOf(LogicException::class)
        ->and($thrown?->getMessage())->toBe('The page [company] declares a form but no public save() method.');
});

it('records media usages for the owner', function () {
    Schema::create('media_using_models', function ($table) {
        $table->id();
        $table->timestamps();
    });
    actingAsCompanyUser();
    $media = Media::factory()->image()->create();
    $owner = MediaUsingModel::query()->create();

    $page = Livewire::test(CompanyPage::class);
    $page->instance()->form->recordMediaUsages($owner, ['logo_id' => $media->id, 'name' => 'Acme']);

    expect(MediaUsage::query()->where('usable_id', $owner->id)->get(['media_id', 'field'])->toArray())
        ->toBe([['media_id' => $media->id, 'field' => 'logo_id']]);

    $page->instance()->form->recordMediaUsages($owner, ['logo_id' => null]);

    expect(MediaUsage::query()->count())->toBe(0);
});

it('reads all pickers in one query', function () {
    actingAsCompanyUser();
    $logo = Media::factory()->image()->create();
    $photo = Media::factory()->image()->create();

    $count = function (array $stored): int {
        session(['company' => $stored]);
        Livewire::test(CompanyPage::class); // warms what the first render loads once
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(CompanyPage::class);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $one = $count(['logo_id' => $logo->id]);
    $two = $count(['logo_id' => $logo->id, 'photos' => [$photo->id]]);

    expect($two)->toBe($one);
});

it('draws the form in a page own view', function () {
    actingAsCompanyUser(['own-view-form.view']);

    Livewire::test(OwnViewFormPage::class)
        ->assertSeeHtml('data-test="own-view-form"')
        ->assertSeeHtml('id="page-form"')
        ->assertSee(__('hata_pages.own-view-form.fields.motto'));
});

it('gives the form views the page context', function () {
    $user = actingAsCompanyUser();
    $page = Livewire::test(CompanyPage::class)->instance();

    Livewire::test(CompanyPage::class)->assertSee('Drawn for pages.company without a record');

    $context = (fn () => $this->formContext())->call($page);

    expect($context->target)->toBe('pages.company')
        ->and($context->actor?->getKey())->toBe($user->getKey())
        ->and($context->creating)->toBeFalse()
        ->and($context->type)->toBeNull();
});

it('refuses to draw the form outside a component that interacts with it', function () {
    $form = Form::make([TextInput::make('name')]);

    expect(fn () => $form->toHtml())->toThrow(LogicException::class);
});

it('guards every call', function (string $method, array $arguments) {
    $user = actingAsCompanyUser();
    $page = Livewire::test(CompanyPage::class)->assertOk()->set('data.name', 'Acme');

    $user->revokePermissionTo('company.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user->unsetRelation('permissions');

    $page->call($method, ...$arguments)->assertForbidden();
})->with([
    'save' => ['save', []],
    'save and go' => ['saveAndGo', ['/']],
    'add a row' => ['addRow', ['offices']],
    'move a row' => ['moveRow', ['offices', 0, 1]],
    'remove a row' => ['removeRow', ['offices', 0]],
]);

it('refuses the page to a user without its permission', function () {
    actingAsCompanyUser([]);

    Livewire::test(CompanyPage::class)->assertForbidden();
});

it('adds and moves repeater rows', function () {
    actingAsCompanyUser();

    $page = Livewire::test(CompanyPage::class)
        ->rowAction('add', 'offices')
        ->rowAction('add', 'offices')
        ->set('data.offices.0.city', 'Kyiv')
        ->set('data.offices.1.city', 'Lviv')
        ->rowAction('reorder', 'offices', 0, ['position' => 1]);

    expect(array_column($page->get('data.offices'), 'city'))->toBe(['Lviv', 'Kyiv']);

    $page->rowAction('delete', 'offices', 0);

    expect(array_column($page->get('data.offices'), 'city'))->toBe(['Kyiv']);

    // a field that is no list has no row actions
    Livewire::test(CompanyPage::class)->rowAction('add', 'note')->assertNotFound();
});

it('reads no form on a page without one', function () {
    actingAsCompanyUser(['reports.view']);

    Livewire::test(ReportsPage::class)
        ->assertSet('data', [])
        ->assertDontSeeHtml('id="page-form"');
});
