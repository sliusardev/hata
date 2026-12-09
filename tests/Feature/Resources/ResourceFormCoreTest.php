<?php

use App\Models\User;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineSpec;
use Tests\Fixtures\Resources\Maker;

/*
 * Characterizes the resource form pages across the move of the form logic into `Hata\Forms\Form` and
 * `InteractsWithForm`: the queries the create and edit pages run, and what a save through the page stores.
 */

beforeEach(function () {
    seedRolesAndPermissions();

    test()->actingAs(User::factory()->withPermissions(['admin.access', 'machines.view', 'machines.create', 'machines.edit', 'machines.delete'])->create());
});

/**
 * A machine with a maker, a photo, a gallery, a rich text body with an image and two rows of specs.
 *
 * @return array{machine: Machine, photo: Media, picture: Media, image: Media, maker: Maker}
 */
function coreMachine(): array
{
    $maker = Maker::query()->forceCreate(['name' => 'Bosch']);
    $photo = Media::factory()->image()->create();
    $picture = Media::factory()->image()->create();
    $image = Media::factory()->image()->create();

    $machine = new Machine;
    $machine->forceFill([
        'name' => 'Press',
        'maker_id' => $maker->id,
        'photo_id' => $photo->id,
        'gallery' => [$picture->id],
        'body' => '<p>Steady</p><p><img src="/media/'.$image->key.'" data-media-id="'.$image->id.'"></p>',
        'released_on' => '2026-03-05',
    ])->save();

    MachineSpec::query()->forceCreate(['machine_id' => $machine->id, 'name' => 'Weight', 'value' => '20', 'unit' => 'kg', 'position' => 0]);
    MachineSpec::query()->forceCreate(['machine_id' => $machine->id, 'name' => 'Width', 'value' => '1', 'unit' => 'm', 'position' => 1]);

    return compact('machine', 'photo', 'picture', 'image', 'maker');
}

it('opens the create page in a fixed number of queries', function () {
    Maker::query()->forceCreate(['name' => 'Bosch']);
    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::test('hata::admin.resources.create', ['resource' => 'machines'])
        ->assertSeeHtml('data-test="record-form"')
        ->assertSeeHtml('data-test="save-bar"')
        ->assertSeeHtml('data-test="field-body"');

    expect(count(DB::getQueryLog()))->toBe(3);
});

it('opens the edit page in a fixed number of queries', function () {
    $machine = coreMachine()['machine'];
    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id])
        ->assertSeeHtml('data-test="record-form"')
        ->assertSeeHtml('data-test="save-bar"')
        ->assertSeeHtml('data-test="delete-record"')
        ->assertSeeHtml('data-test="field-specs"');

    expect(count(DB::getQueryLog()))->toBe(7);
});

it('saves the same stored values as before', function () {
    ['machine' => $machine, 'photo' => $photo, 'picture' => $picture, 'image' => $image, 'maker' => $maker] = coreMachine();
    $other = Media::factory()->image()->create();

    $page = Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id])
        ->set('data.name', '  Press 2  ')
        ->set('data.power', '1500')
        ->set('data.gallery', [$other->id, $picture->id])
        ->set('data.body', '<p>New</p><script>x</script><p><img src="/media/'.$image->key.'" data-media-id="'.$image->id.'"></p>')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('record-saved');

    $stored = Machine::query()->findOrFail($machine->id);

    $page->assertSet('data', [
        'name' => 'Press 2',
        'maker_id' => (string) $maker->id,
        'model' => '',
        'power' => 1500,
        'featured' => false,
        'photo_id' => $photo->id,
        'gallery' => [$other->id, $picture->id],
        'body' => $stored->body,
        'released_on' => '2026-03-05',
    ]);

    $usages = MediaUsage::query()->where('usable_type', $machine->getMorphClass())->where('usable_id', $machine->id)
        ->orderBy('field')->orderBy('media_id')->get()->map(fn (MediaUsage $usage): string => "{$usage->field}:{$usage->media_id}")->all();

    expect($stored->name)->toBe('Press 2')
        ->and($stored->power)->toBe(1500)
        ->and($stored->gallery)->toBe([$other->id, $picture->id])
        ->and($stored->body)->not->toContain('script')
        ->and($stored->body)->toContain('data-media-id="'.$image->id.'"')
        ->and($stored->specs()->orderBy('position')->pluck('name')->all())->toBe(['Weight', 'Width'])
        ->and($usages)->toBe(collect(["body:{$image->id}", "gallery:{$picture->id}", "gallery:{$other->id}", "photo_id:{$photo->id}"])->sort()->values()->all());
});

it('shows a field error and stores nothing', function () {
    $machine = coreMachine()['machine'];

    Livewire::test('hata::admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id])
        ->set('data.name', '')
        ->call('save')
        ->assertHasErrors(['data.name'])
        ->assertDispatched('record-form-invalid');

    expect(Machine::query()->findOrFail($machine->id)->name)->toBe('Press');
});
