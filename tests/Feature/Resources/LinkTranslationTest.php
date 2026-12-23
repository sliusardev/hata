<?php

use App\Models\User;
use Hata\Actions\Resources\LinkTranslation;
use Hata\Actions\Resources\UnlinkTranslation;
use Hata\Exceptions\ProtectedActionException;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductCategory;
use Tests\Fixtures\Resources\ProductResource;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true], ['code' => 'de', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
});

function linkEditor(): User
{
    return User::factory()->withPermissions(['admin.access', 'products.view', 'products.create', 'products.edit'])->create();
}

/**
 * @param  array<string, mixed>  $more
 */
function linkProduct(string $name, string $locale = 'en', ?string $group = null, array $more = []): Product
{
    /** @var Product */
    return Product::query()->create(['name' => $name, 'slug' => $name, 'locale' => $locale, ...($group !== null ? ['translation_group' => $group] : []), ...$more]);
}

/**
 * The key of the refusal the closure throws, or null.
 */
function linkRefusal(Closure $action): ?string
{
    try {
        $action();
    } catch (ProtectedActionException $exception) {
        return $exception->getMessage();
    }

    return null;
}

it('links a record into another\'s group and gives it the group\'s shared values', function () {
    $en = linkProduct('drill', more: ['code' => 'D-1']);
    $de = linkProduct('bohrer', 'de', $en->translation_group, ['code' => 'D-1']);
    $uk = linkProduct('dryl', more: ['code' => 'OLD'], locale: 'uk');
    $ukTranslation = linkProduct('other-uk-sibling', 'de', $uk->translation_group);
    Carbon::setTestNow(now()->addHour());

    app(LinkTranslation::class)->handle(linkEditor(), new ProductResource, $en, $uk);

    $fresh = $uk->fresh();

    expect($fresh?->translation_group)->toBe($en->translation_group)
        ->and($fresh?->code)->toBe('D-1')
        ->and($fresh?->updated_at?->equalTo($uk->updated_at))->toBeTrue()
        ->and($ukTranslation->fresh()?->translation_group)->toBe($ukTranslation->translation_group)
        ->and($en->fresh()?->translations()->pluck('id')->sort()->values()->all())->toBe([$de->id, $uk->id]);
});

it('refuses to link what cannot be linked', function () {
    $editor = linkEditor();
    $link = fn (Product $record, mixed $other) => linkRefusal(fn () => app(LinkTranslation::class)->handle($editor, new ProductResource, $record, $other));
    $en = linkProduct('drill');
    $sibling = linkProduct('dryl', 'uk', $en->translation_group);
    $trashed = linkProduct('bohrer', 'de');
    $trashed->delete();
    $sameLanguage = linkProduct('saw');
    $ukRecord = linkProduct('saw-uk', 'uk');
    $other = linkProduct('hammer');
    $other->delete();
    $deGroup = linkProduct('hammer-de', 'de');
    linkProduct('hammer-de-gone', 'uk', $deGroup->translation_group)->delete();

    expect($link($en, $sibling))->toBe(__('hata::resources.translations.cannot_link'))
        ->and($link($en, $trashed))->toBe(__('hata::resources.translations.cannot_link'))
        ->and($link($trashed, $en))->toBe(__('hata::resources.translations.cannot_link'))
        ->and($link($en, ProductCategory::query()->create(['name' => 'Tools'])))->toBe(__('hata::resources.translations.cannot_link'))
        ->and($link($en, $sameLanguage))->toBe(__('hata::resources.translations.taken'))
        // A trashed translation still holds its language.
        ->and($link($deGroup, $ukRecord))->toBe(__('hata::resources.translations.taken'))
        ->and($ukRecord->fresh()?->translation_group)->toBe($ukRecord->translation_group);
});

it('needs edit on both records to link', function () {
    $creator = User::factory()->withPermissions(['admin.access', 'products.view', 'products.create'])->create();

    expect(fn () => app(LinkTranslation::class)->handle($creator, new ProductResource, linkProduct('drill'), linkProduct('dryl', 'uk')))
        ->toThrow(AuthorizationException::class);
});

it('names the shared values a linked record would take', function () {
    $en = linkProduct('drill', more: ['code' => 'D-1']);
    $uk = linkProduct('dryl', 'uk', more: ['code' => 'OLD']);
    $same = linkProduct('saw', 'uk', more: ['code' => 'D-1']);

    expect((new ProductResource)->sharedDifferences($en, $uk))->toBe(['Code' => ['from' => 'OLD', 'to' => 'D-1']])
        ->and((new ProductResource)->sharedDifferences($en, $same))->toBe([]);
});

it('unlinks a record into a group of its own', function () {
    $en = linkProduct('drill', more: ['code' => 'D-1']);
    $uk = linkProduct('dryl', 'uk', $en->translation_group, ['code' => 'D-1']);
    Carbon::setTestNow(now()->addHour());

    app(UnlinkTranslation::class)->handle(linkEditor(), new ProductResource, $uk);

    $fresh = $uk->fresh();

    expect($fresh?->translation_group)->not->toBe($en->translation_group)
        ->and($fresh?->translation_group)->toHaveLength(26)
        ->and($uk->translation_group)->toBe($fresh?->translation_group)
        ->and($fresh?->code)->toBe('D-1')
        ->and($fresh?->updated_at?->equalTo($uk->getOriginal('updated_at')))->toBeTrue()
        ->and($en->fresh()?->translations()->all())->toBe([]);
});

it('refuses to unlink a record alone in its group or in the trash', function () {
    $editor = linkEditor();
    $alone = linkProduct('drill');
    $trashed = linkProduct('dryl', 'uk', linkProduct('saw')->translation_group);
    $trashed->delete();

    expect(linkRefusal(fn () => app(UnlinkTranslation::class)->handle($editor, new ProductResource, $alone)))->toBe(__('hata::resources.translations.alone'))
        ->and(linkRefusal(fn () => app(UnlinkTranslation::class)->handle($editor, new ProductResource, $trashed)))->toBe(__('hata::resources.translations.trashed'));
});

it('locks the whole group in key order to unlink, the record\'s own row too', function () {
    $en = linkProduct('drill');
    $uk = linkProduct('dryl', 'uk', $en->translation_group);
    $editor = linkEditor();
    DB::flushQueryLog();
    DB::enableQueryLog();

    app(UnlinkTranslation::class)->handle($editor, new ProductResource, $uk);

    $first = collect(DB::getQueryLog())->first(fn (array $query): bool => str_contains($query['query'], 'fixture_products'));
    $sql = str_replace(['"', '`'], '', $first['query']);

    expect($sql)->toStartWith('select id from fixture_products where translation_group = ? order by id asc')
        ->and($first['bindings'])->toBe([$en->translation_group]);
});

it('refuses to unlink a record another request took out of the group meanwhile', function () {
    $en = linkProduct('drill');
    $uk = linkProduct('dryl', 'uk', $en->translation_group);
    linkProduct('bohrer', 'de', $en->translation_group);
    $stale = Product::query()->findOrFail($uk->id);
    app(UnlinkTranslation::class)->handle(linkEditor(), new ProductResource, $uk);

    expect(linkRefusal(fn () => app(UnlinkTranslation::class)->handle(linkEditor(), new ProductResource, $stale)))->toBe(__('hata::resources.translations.alone'))
        ->and($uk->fresh()?->translation_group)->toBe($uk->translation_group);
});
