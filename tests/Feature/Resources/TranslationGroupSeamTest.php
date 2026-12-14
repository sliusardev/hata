<?php

use App\Models\User;
use Hata\Actions\Resources\LinkTranslation;
use Hata\Actions\Resources\SaveRecord;
use Hata\Actions\Resources\UnlinkTranslation;
use Hata\Exceptions\ProtectedActionException;
use Hata\Forms\Components\TextInput;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Resources\NewTranslation;
use Hata\Resources\Resource;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Fixtures\Resources\Product;

/**
 * The pages type as a resource over `entries` (a content type becomes one in the next task): its translations on the
 * `entry_group_id` column, a shared value in the `shared` JSON column.
 */
class SeamPagesResource extends Resource
{
    public static string $model = Entry::class;

    public function key(): string
    {
        return 'pages';
    }

    public function form(): array
    {
        return [
            TextInput::make('title')->required(),
            TextInput::make('shared.price')->shared(),
        ];
    }

    public function table(): array
    {
        return [];
    }

    public function beforeCreate(Model $record, array $data): void
    {
        $this->beforeSave($record, $data);
    }

    public function beforeSave(Model $record, array $data): void
    {
        $record->setAttribute('type', 'pages');
        $record->setAttribute('slug', $record->getAttribute('slug') ?? Str::slug((string) ($data['title'] ?? '')));
        $record->setAttribute('path', $record->getAttribute('path') ?? $record->getAttribute('slug'));
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true], ['code' => 'de', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
});

function seamEditor(): User
{
    return User::factory()->withPermissions(['admin.access', 'pages.view', 'pages.create', 'pages.edit'])->create();
}

/**
 * @param  array<string, mixed>  $more
 */
function seamPage(string $slug, string $locale = 'en', ?int $group = null, array $more = []): Entry
{
    /** @var Entry */
    return Entry::query()->create([
        'type' => 'pages',
        'locale' => $locale,
        'title' => ucfirst($slug),
        'slug' => $slug,
        'path' => $slug,
        ...($group !== null ? ['entry_group_id' => $group] : []),
        ...$more,
    ]);
}

it('gives a new entry an anchor row of its type, and reads the group through the trait', function () {
    $page = seamPage('about');
    $translation = seamPage('pro-nas', 'uk', $page->entry_group_id);

    expect($page->translationGroupColumn())->toBe('entry_group_id')
        ->and(EntryGroup::query()->whereKey($page->entry_group_id)->value('type'))->toBe('pages')
        ->and($page->groupRecords()->pluck('id')->sort()->values()->all())->toBe([$page->id, $translation->id])
        ->and($page->translations()->pluck('id')->all())->toBe([$translation->id])
        ->and($page->translationIn('uk')?->id)->toBe($translation->id)
        ->and(Entry::query()->inLocale('uk')->pluck('id')->all())->toBe([$translation->id]);
});

it('gives a new translation saved through the resource the source\'s anchor row, and moves it', function () {
    $page = seamPage('about', more: ['shared' => ['price' => 10]]);
    Carbon::setTestNow(now()->addHour());

    $translation = app(SaveRecord::class)->handle(seamEditor(), new SeamPagesResource, null, ['title' => 'Про нас', 'shared' => ['price' => '10']], translation: new NewTranslation('uk', $page));

    expect($translation->getAttribute('entry_group_id'))->toBe($page->entry_group_id)
        ->and(EntryGroup::query()->count())->toBe(1)
        ->and(EntryGroup::query()->find($page->entry_group_id)?->updated_at?->toDateTimeString())->toBe(now()->toDateTimeString());
});

it('unlinks an entry into a new anchor row of its type and leaves the placement with the group it left', function () {
    $page = seamPage('about', more: ['shared' => ['price' => 10]]);
    $translation = seamPage('pro-nas', 'uk', $page->entry_group_id, ['shared' => ['price' => 10]]);
    $old = $page->entry_group_id;
    BlockPlacement::query()->create(['entry_group_id' => $old, 'position' => 'footer', 'order' => 0, 'visibility' => 'all', 'targets' => null, 'fallback' => false]);
    Carbon::setTestNow(now()->addHour());

    app(UnlinkTranslation::class)->handle(seamEditor(), new SeamPagesResource, $translation);

    $translation->refresh();
    $new = EntryGroup::query()->find($translation->entry_group_id);

    expect($translation->entry_group_id)->not->toBe($old)
        ->and($new?->type)->toBe('pages')
        ->and($translation->shared)->toBe(['price' => 10])
        ->and(BlockPlacement::query()->where('entry_group_id', $old)->exists())->toBeTrue()
        ->and(Entry::query()->where('entry_group_id', $old)->pluck('id')->all())->toBe([$page->id])
        ->and(EntryGroup::query()->find($old)?->updated_at?->toDateTimeString())->toBe(now()->toDateTimeString());
});

it('refuses to unlink an entry alone in its group without making an anchor row', function () {
    $page = seamPage('about');
    $before = EntryGroup::query()->count();

    expect(fn () => app(UnlinkTranslation::class)->handle(seamEditor(), new SeamPagesResource, $page))
        ->toThrow(ProtectedActionException::class);

    expect(EntryGroup::query()->count())->toBe($before);
});

it('links an entry into another group, deleting the anchor row it leaves empty and touching the group it joins', function () {
    $page = seamPage('about', more: ['shared' => ['price' => 10, 'legacy' => 'kept']]);
    $other = seamPage('uber', 'de', more: ['shared' => ['price' => 99]]);
    $left = $other->entry_group_id;
    Carbon::setTestNow(now()->addHour());

    app(LinkTranslation::class)->handle(seamEditor(), new SeamPagesResource, $page, $other);

    $other->refresh();

    expect($other->entry_group_id)->toBe($page->entry_group_id)
        ->and($other->shared)->toBe(['price' => 10, 'legacy' => 'kept'])
        ->and(EntryGroup::query()->whereKey($left)->exists())->toBeFalse()
        ->and(EntryGroup::query()->find($page->entry_group_id)?->updated_at?->toDateTimeString())->toBe(now()->toDateTimeString());
});

it('keeps the anchor row a linked entry leaves while a trashed entry still holds it', function () {
    $page = seamPage('about');
    $other = seamPage('uber', 'de');
    $left = $other->entry_group_id;
    seamPage('pro-nas', 'uk', $left)->delete();

    app(LinkTranslation::class)->handle(seamEditor(), new SeamPagesResource, $page, $other);

    expect(EntryGroup::query()->whereKey($left)->exists())->toBeTrue();
});

it('still gives a site resource\'s new record a ULID group', function () {
    $product = Product::query()->create(['name' => 'Drill', 'slug' => 'drill']);

    expect(Str::isUlid((string) $product->translation_group))->toBeTrue()
        ->and($product->translationGroupColumn())->toBe('translation_group');
});
