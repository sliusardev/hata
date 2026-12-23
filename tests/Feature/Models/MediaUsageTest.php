<?php

use App\Models\User;
use Hata\Actions\Media\DeleteFolder;
use Hata\Actions\Media\DeleteMedia;
use Hata\Livewire\Admin\Media\MediaLibraryPage;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\MediaFolder;
use Hata\Models\MediaUsage;
use Hata\Models\Setting;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Fixtures\MediaUsingModel;
use Tests\Fixtures\ProductsType;

require_once __DIR__.'/../../fixtures/MediaUsingModel.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    seedRolesAndPermissions();
    Schema::create('media_using_models', function ($table) {
        $table->id();
        $table->timestamps();
    });
    MediaUsingModel::$forgotten = [];
});

function usageOf(Media $media, $usable, string $field = 'cover'): MediaUsage
{
    return MediaUsage::query()->create([
        'media_id' => $media->id,
        'usable_type' => $usable->getMorphClass(),
        'usable_id' => $usable->getKey(),
        'field' => $field,
    ]);
}

it('delegates label and url to a usable that implements UsesMedia', function () {
    $usable = MediaUsingModel::query()->create();
    $usage = usageOf(Media::factory()->create(), $usable, 'logo');
    $viewer = User::factory()->create();

    expect($usage->label())->toBe('Fixture '.$usable->id.' / logo')
        ->and($usage->url($viewer))->toBe('https://example.test/fixtures/'.$usable->id)
        ->and($usage->url(null))->toBeNull();
});

it('falls back to "Type #id" for a plain model and for a missing row', function () {
    $media = Media::factory()->create();
    $user = User::factory()->create();

    $plain = usageOf($media, $user);
    $missing = usageOf($media, new MediaUsingModel(['id' => 999]), 'gone');

    expect($plain->label())->toBe(__('hata::media.details.usage_item', ['type' => 'User', 'id' => $user->id]))
        ->and($plain->url($user))->toBeNull()
        ->and($missing->label())->toBe(__('hata::media.details.usage_item', ['type' => 'MediaUsingModel', 'id' => 999]))
        ->and($missing->url($user))->toBeNull();
});

it('forgets every usage of the given media on usables that implement UsesMedia', function () {
    $usable = MediaUsingModel::query()->create();
    [$one, $two, $other] = Media::factory()->count(3)->create();
    usageOf($one, $usable, 'a');
    usageOf($two, $usable, 'b');
    usageOf($other, $usable, 'c');
    usageOf($one, User::factory()->create());

    MediaUsage::forgetAll([$one, $two]);

    expect(MediaUsingModel::$forgotten)->toEqualCanonicalizing([
        [$usable->id, 'a', $one->id],
        [$usable->id, 'b', $two->id],
    ]);
});

it('forgets usages when a file is deleted', function () {
    $actor = User::factory()->withPermissions(['admin.access', 'media.view', 'media.delete'])->create();
    $usable = MediaUsingModel::query()->create();
    $media = Media::factory()->create();
    usageOf($media, $usable, 'logo_light');

    app(DeleteMedia::class)->handle($actor, $media);

    expect(MediaUsingModel::$forgotten)->toBe([[$usable->id, 'logo_light', $media->id]]);
});

it('forgets usages of files inside subfolders when a folder is deleted', function () {
    $actor = User::factory()->withPermissions(['admin.access', 'media.view', 'media.edit', 'media.delete'])->create();
    $parent = MediaFolder::factory()->create();
    $child = MediaFolder::factory()->create(['parent_id' => $parent->id]);
    $media = Media::factory()->inFolder($child)->create();
    $usable = MediaUsingModel::query()->create();
    usageOf($media, $usable, 'logo_dark');

    app(DeleteFolder::class)->handle($actor, $parent);

    expect(MediaUsingModel::$forgotten)->toBe([[$usable->id, 'logo_dark', $media->id]]);
});

it('shows the usage label and link in the details panel and the delete dialog', function () {
    $user = User::factory()->withPermissions(['admin.access', 'media.view', 'media.delete'])->create();
    $this->actingAs($user);
    $usable = MediaUsingModel::query()->create();
    $media = mediaWithFiles();
    usageOf($media, $usable, 'logo');
    $label = 'Fixture '.$usable->id.' / logo';
    $href = 'https://example.test/fixtures/'.$usable->id;

    Livewire::test(MediaLibraryPage::class)
        ->call('select', $media->id)
        ->assertSeeHtml('href="'.$href.'"')
        ->assertSee($label)
        ->call('confirmDelete', $media->id)
        ->assertSee($label);
});

it('reaches a usable in the trash and keeps reaching usables without soft deletes', function () {
    $media = Media::factory()->image()->create();
    $entry = Entry::factory()->page()->create([
        'title' => 'About',
        'image_id' => $media->id,
        'body' => '<p>Text</p><img data-media-id="'.$media->id.'" alt="">',
    ]);
    $entry->delete();
    usageOf($media, $entry, 'image_id');
    usageOf($media, $entry, 'body');

    app(SiteSettings::class)->put(['logo_light' => $media->id]);
    $setting = Setting::query()->where('key', 'logo_light')->firstOrFail();
    usageOf($media, $setting, 'logo_light');

    expect(MediaUsage::query()->where('usable_id', $entry->id)->where('usable_type', $entry->getMorphClass())->first()->label())
        ->toBe(__('hata::content.usage.entry', ['type' => __('hata::content.types.pages.label'), 'title' => 'About']));

    MediaUsage::forgetAll([$media]);

    $trashed = Entry::withTrashed()->find($entry->id);

    expect($trashed->image_id)->toBeNull()
        ->and($trashed->body)->toBe('<p>Text</p>')
        ->and($trashed->trashed())->toBeTrue()
        ->and(app(SiteSettings::class)->value('logo_light'))->toBeNull();
});

it('names the first places in a fixed number of queries and counts the rest', function (int $places) {
    $media = Media::factory()->create();
    $other = Media::factory()->create();
    $records = Entry::factory()->count($places)->create(['type' => 'pages', 'body' => 'A body the names do not read']);
    $records->each(fn (Entry $entry) => usageOf($media, $entry, 'image_id'));
    usageOf($media, MediaUsingModel::query()->create());
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $queries = function (Closure $act): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $component = $act(Livewire::test(MediaLibraryPage::class));
        DB::disableQueryLog();

        return [$component, collect(DB::getQueryLog())
            ->map(fn (array $query): string => str_replace(['`', '"'], '', $query['query']))
            ->filter(fn (string $sql): bool => preg_match('/from (entries|media_usages|media_using_models) /', $sql) === 1 && ! str_contains($sql, 'from media '))
            ->values()];
    };

    [$details, $sql] = $queries(fn ($page) => $page->call('select', $media->id));

    $details->assertSee(route('admin.content.edit', ['pages', $records->first()->id]));
    $places + 1 > MediaUsage::SHOWN
        ? $details->assertSee('and '.($places + 1 - MediaUsage::SHOWN).' more places')
        : $details->assertDontSee('more place');
    expect($sql->filter(fn (string $query): bool => str_contains($query, 'entries'))->count())->toBe(1)
        ->and($sql->count())->toBeLessThanOrEqual(3)
        ->and($sql->implode("\n"))->not->toContain('body');

    [$dialog, $sql] = $queries(fn ($page) => $page->call('confirmDelete', $media->id));

    $dialog->assertSee('Used in '.($places + 1).' places:');
    expect($sql->count())->toBeLessThanOrEqual(3);

    // several files: how many of them are used, no names
    [$bulk] = $queries(fn ($page) => $page->set('selected', [$media->id, $other->id])->call('confirmBulkDelete'));

    $bulk->assertSee('1 of the 2 selected files is used somewhere.');
})->with([3, 45]);

it('keeps what another request saved between the read of a record and the removal of a deleted file', function () {
    seedRolesAndPermissions();
    app(ContentTypes::class)->register(new ProductsType);
    $actor = User::factory()->withRole('super-admin')->create();
    $media = Media::factory()->create();
    $entry = saveEntry($actor, 'products', 'en', ['title' => 'Drill', 'slug' => 'drill', 'fields' => ['price' => 5, 'cover' => $media->id, 'subtitle' => 'old']]);
    $saved = false;

    // the other request commits after the usage's record was read and before it is written
    DB::listen(function (QueryExecuted $query) use (&$saved, $entry) {
        if (! $saved && preg_match('/^select .* from .entries. where .entries.\..id./', $query->sql) === 1) {
            $saved = true;
            $fields = json_decode((string) DB::table('entries')->where('id', $entry->id)->value('fields'), true);
            DB::table('entries')->where('id', $entry->id)->update(['fields' => json_encode([...$fields, 'subtitle' => 'new'])]);
        }
    });

    app(DeleteMedia::class)->handle($actor, $media);

    expect($saved)->toBeTrue()
        ->and($entry->fresh()?->fields['subtitle'])->toBe('new')
        ->and($entry->fresh()?->fields['cover'])->toBeNull();
});
