<?php

use App\Models\User;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Models\Media;
use Hata\Resources\Resources;
use Hata\Support\Resources\SharedDifferences;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductResource;

/**
 * Products whose shared fields are a file, a choice and a toggle, to see each as the link dialog shows it.
 */
class SharedKindsProductResource extends ProductResource
{
    public function form(): array
    {
        return [
            TextInput::make('name')->required()->searchable(),
            TextInput::make('slug')->required()->unique(),
            Select::make('code')->options(['a' => 'Alpha', 'b' => 'Beta'])->shared(),
            MediaFile::make('photo_id')->shared(),
            Toggle::make('summary')->shared(),
        ];
    }

    public function key(): string
    {
        return 'shared-kinds';
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    app(Resources::class)->register(new SharedKindsProductResource);
});

/**
 * @param  array<string, mixed>  $more
 */
function sharedKindsProduct(string $name, string $locale, array $more = []): Product
{
    /** @var Product */
    return Product::query()->create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'search_index' => mb_strtolower($name), 'locale' => $locale, ...$more]);
}

it('shows a shared file by its name and thumbnail, an option by its label, a toggle as Yes or No, and empty as a dash', function () {
    $photo = Media::factory()->image()->create(['name' => 'drill-photo.jpg', 'thumb_path' => 'thumbs/drill-photo.webp']);
    $drill = sharedKindsProduct('Drill', 'en', ['code' => 'a', 'photo_id' => $photo->id, 'summary' => '1']);
    $dryl = sharedKindsProduct('Дриль', 'uk', ['code' => 'b', 'photo_id' => null, 'summary' => '0']);

    $rows = SharedDifferences::forDialog(app(Resources::class)->get('shared-kinds'), $drill, $dryl);

    expect(array_column($rows, 'label'))->toHaveCount(3)
        ->and(array_map(fn (array $row): array => [$row['from']['text'], $row['to']['text']], $rows))->toBe([
            ['Beta', 'Alpha'],
            ['—', 'drill-photo.jpg'],
            ['No', 'Yes'],
        ])
        ->and($rows[1]['to']['thumb'])->toBe($photo->thumbUrl())
        ->and($rows[1]['from']['thumb'])->toBeNull()
        // The stored values stay what the site's code reads.
        ->and(array_values(app(Resources::class)->get('shared-kinds')->sharedDifferences($drill, $dryl))[1])->toBe(['from' => null, 'to' => $photo->id]);
});

it('shows the human values in the link dialog, with one Cancel', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'shared-kinds.view', 'shared-kinds.edit'])->create());
    $photo = Media::factory()->image()->create(['name' => 'drill-photo.jpg', 'thumb_path' => 'thumbs/drill-photo.webp']);
    $drill = sharedKindsProduct('Drill', 'en', ['code' => 'a', 'photo_id' => $photo->id]);
    $dryl = sharedKindsProduct('Дриль', 'uk', ['code' => 'b']);

    $html = Livewire::test('hata::resource-translation-picker', ['resourceKey' => 'shared-kinds', 'recordId' => $drill->id])
        ->call('choose', 'uk')
        ->call('pick', $dryl->id)
        ->assertSet('confirmingId', $dryl->id)
        ->assertSeeHtml('src="'.e($photo->thumbUrl()).'"')
        ->assertSee('drill-photo.jpg')
        ->assertSee('Alpha')
        ->assertDontSee('>'.$photo->id.'<', false)
        ->assertDontSeeHtml('data-test="link-confirm-cancel"')
        ->html();

    expect(substr_count($html, '>Cancel<'))->toBeLessThanOrEqual(1);
});
