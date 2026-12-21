<?php

use App\Models\User;
use Hata\Actions\Media\OptimizeImage;
use Hata\Livewire\Admin\Settings\MediaSettingsPage;
use Hata\Models\Media;
use Hata\Models\Setting;
use Hata\Support\Media\OptimizationRun;
use Hata\Support\Media\OptimizationRunStore;
use Hata\Support\Media\ServerCapabilities;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('admin')->create());
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function mediaPageInput(array $overrides = []): array
{
    return [
        'data.media_optimize' => true,
        'data.media_max_side' => '2560',
        'data.media_quality' => '70',
        'data.media_format' => 'original',
        'data.media_strip_exif' => false,
        'data.media_client_resize' => false,
        'data.media_keep_originals' => false,
        'data.media_max_image_mb' => '40',
        'data.media_max_document_mb' => '25',
        ...$overrides,
    ];
}

function fakeMediaPageServerCap(?int $bytes): void
{
    $capabilities = Mockery::mock(ServerCapabilities::class)->makePartial();
    $capabilities->shouldReceive('uploadCapBytes')->andReturn($bytes);
    app()->instance(ServerCapabilities::class, $capabilities);
}

it('is the Media tab of the settings cluster, with the quality on a slider and the server cap', function () {
    fakeMediaPageServerCap(64 * 1024 * 1024);

    expect(route('admin.pages.media-settings', absolute: false))->toBe('/admin/settings/media');
    $this->get('/admin/settings/media')->assertOk()->assertSee(__('hata::site_settings.media.optimize_section'));

    Livewire::test(MediaSettingsPage::class)
        ->assertSet('data.media_quality', 80)
        ->assertSeeHtml('type="range"')
        ->assertSeeHtml('data-test="slider-value-media_quality">80<')
        ->assertSee(__('hata::site_settings.media.quality_smaller'))
        ->assertSeeHtml('data-test="media-server-cap"')
        ->assertSee('64 MB');
});

it('draws no server cap when PHP sets none', function () {
    fakeMediaPageServerCap(null);

    Livewire::test(MediaSettingsPage::class)->assertDontSeeHtml('data-test="media-server-cap"');
});

it('shows the optimization options in the browser only while optimization is on', function () {
    fakeMediaPageServerCap(null);
    $shown = 'x-show="'.e("((\$get) => (\$get('media_optimize'))");

    $page = Livewire::test(MediaSettingsPage::class);

    foreach (['media_max_side', 'media_quality', 'media_format', 'media_strip_exif', 'media_client_resize', 'media_keep_originals', 'media_optimize_existing'] as $field) {
        $page->assertSeeHtml('data-test="field-'.$field.'"  '.$shown);
    }
});

it('lists AVIF as a format that cannot be chosen, with the reason', function () {
    fakeMediaPageServerCap(null);

    $avif = Livewire::test(MediaSettingsPage::class)
        ->assertSee(__('hata::site_settings.media.format_webp_description'))
        ->assertSee(__('hata::site_settings.media.format_avif_unsupported'))
        ->html();

    expect(preg_replace('/\s+/', ' ', $avif))->toMatch('/<input type="radio" name="data.media_format" value="avif" wire:model="data.media_format"\s*disabled/');
});

it('saves the media settings and applies them to config', function () {
    fakeMediaPageServerCap(null);

    Livewire::test(MediaSettingsPage::class)
        ->set(mediaPageInput())
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.pages.media-settings'));

    expect(config('hata.media.optimize.max_side'))->toBe(2560)
        ->and(config('hata.media.optimize.quality'))->toBe(70)
        ->and(config('hata.media.optimize.format'))->toBe('original')
        ->and(config('hata.media.optimize.strip_exif'))->toBeFalse()
        ->and(config('hata.media.optimize.client_resize'))->toBeFalse()
        ->and(config('hata.media.optimize.keep_originals'))->toBeFalse()
        ->and(config('hata.media.optimize.enabled'))->toBeTrue()
        ->and(config('hata.media.limits.image_mb'))->toBe(40)
        ->and(config('hata.media.limits.document_mb'))->toBe(25);

    Livewire::test(MediaSettingsPage::class)
        ->set(mediaPageInput(['data.media_max_side' => 'none']))
        ->call('save')
        ->assertHasNoErrors();

    expect(config('hata.media.optimize.max_side'))->toBeNull();

    Livewire::test(MediaSettingsPage::class)
        ->assertSet('data.media_max_side', 'none');
});

it('refuses a limit above the server cap', function () {
    fakeMediaPageServerCap(10 * 1024 * 1024);

    Livewire::test(MediaSettingsPage::class)
        ->set(mediaPageInput(['data.media_max_image_mb' => '11', 'data.media_max_document_mb' => '5']))
        ->call('save')
        ->assertHasErrors(['data.media_max_image_mb'])
        ->assertHasNoErrors(['data.media_max_document_mb']);

    expect(Setting::query()->where('key', 'media_max_image_mb')->exists())->toBeFalse();
});

it('refuses an out-of-range quality and an unknown format', function () {
    fakeMediaPageServerCap(null);

    Livewire::test(MediaSettingsPage::class)
        ->set(mediaPageInput(['data.media_quality' => '10', 'data.media_format' => 'avif']))
        ->call('save')
        ->assertHasErrors(['data.media_quality', 'data.media_format']);
});

it('keeps other tabs untouched', function () {
    fakeMediaPageServerCap(null);

    Livewire::test(MediaSettingsPage::class)
        ->set(mediaPageInput())
        ->set('data.site_name', 'Changed')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::query()->where('key', 'site_name')->exists())->toBeFalse()
        ->and(Setting::query()->where('key', 'media_quality')->exists())->toBeTrue();
});

it('lets untouched limits pass on a server with a low cap', function () {
    fakeMediaPageServerCap(2 * 1024 * 1024);

    Livewire::test(MediaSettingsPage::class)
        ->set('data.media_quality', '65')
        ->call('save')
        ->assertHasNoErrors();

    expect(config('hata.media.optimize.quality'))->toBe(65);
});

it('checks a changed limit against a low cap', function () {
    fakeMediaPageServerCap(2 * 1024 * 1024);

    Livewire::test(MediaSettingsPage::class)
        ->set('data.media_max_image_mb', '40')
        ->call('save')
        ->assertHasErrors(['data.media_max_image_mb'])
        ->set('data.media_max_image_mb', '1')
        ->call('save')
        ->assertHasNoErrors();

    expect(config('hata.media.limits.image_mb'))->toBe(1);
});

describe('optimize existing card', function () {
    beforeEach(fn () => fakeMediaPageServerCap(null));

    it('shows the candidate count and the estimated saving', function () {
        Media::factory()->image()->create(['size' => 1_048_576, 'optimized_with' => null]);
        Media::factory()->image()->create(['size' => 1_048_576, 'optimized_with' => 'webp:1920:50:exif0']);
        Media::factory()->image()->create(['size' => 1_048_576, 'optimized_with' => app(OptimizeImage::class)->fingerprint()]);

        Livewire::test(MediaSettingsPage::class)
            ->assertSeeHtml('data-test="optimize-existing-card"')
            ->assertSeeHtml('data-test="optimize-existing-count">2<')
            ->assertSee('1.1 MB')
            ->assertSeeHtml(route('admin.pages.media-optimize'));
    });

    it('says all images match when there are no candidates', function () {
        Livewire::test(MediaSettingsPage::class)
            ->assertSee(__('hata::site_settings.media.existing_none'))
            ->assertDontSeeHtml('data-test="optimize-existing-count"');
    });

    it('shows the progress of a running run instead of the estimate', function () {
        Media::factory()->image()->create(['optimized_with' => null]);
        app(OptimizationRunStore::class)->save(new OptimizationRun(
            id: (string) Str::ulid(),
            status: 'running',
            fingerprint: app(OptimizeImage::class)->fingerprint(),
            cursor: 0,
            total: 5,
            counts: ['optimized' => 2],
            bytesBefore: 0,
            bytesAfter: 0,
            startedAt: now()->toImmutable(),
        ));

        Livewire::test(MediaSettingsPage::class)
            ->assertSeeHtml('data-test="optimize-existing-progress"')
            ->assertSee(trans_choice('hata::media.batch.progress', 5, ['processed' => 2, 'total' => 5]))
            ->assertDontSeeHtml('data-test="optimize-existing-count"');
    });

    it('shows no counts while optimization is stored as off', function () {
        config(['hata.media.optimize.enabled' => false]);
        Media::factory()->image()->create(['optimized_with' => null]);

        Livewire::test(MediaSettingsPage::class)
            ->set('data.media_optimize', true)
            ->assertSeeHtml('data-test="optimize-existing-unsaved"')
            ->assertDontSeeHtml('data-test="optimize-existing-count"')
            ->assertDontSeeHtml(route('admin.pages.media-optimize'));
    });

    it('shows a paused run with its status', function () {
        Media::factory()->image()->create(['optimized_with' => null]);
        app(OptimizationRunStore::class)->save(new OptimizationRun(
            id: (string) Str::ulid(),
            status: 'paused',
            fingerprint: app(OptimizeImage::class)->fingerprint(),
            cursor: 0,
            total: 4,
            counts: ['optimized' => 1],
            bytesBefore: 0,
            bytesAfter: 0,
            startedAt: now()->toImmutable(),
        ));

        Livewire::test(MediaSettingsPage::class)
            ->assertSeeHtml('data-test="optimize-existing-progress"')
            ->assertSee(__('hata::media.optimize.status.paused'))
            ->assertSee(trans_choice('hata::media.batch.progress', 4, ['processed' => 1, 'total' => 4]))
            ->assertSeeHtml(route('admin.pages.media-optimize'));
    });

    it('ignores a stale run and shows the estimate', function () {
        Media::factory()->image()->create(['optimized_with' => null]);
        app(OptimizationRunStore::class)->save(new OptimizationRun(
            id: (string) Str::ulid(),
            status: 'running',
            fingerprint: 'webp:1:1:old',
            cursor: 0,
            total: 9,
            counts: ['optimized' => 3],
            bytesBefore: 0,
            bytesAfter: 0,
            startedAt: now()->toImmutable(),
        ));

        Livewire::test(MediaSettingsPage::class)
            ->assertDontSeeHtml('data-test="optimize-existing-progress"')
            ->assertSeeHtml('data-test="optimize-existing-count">1<');
    });

    it('is hidden without media.edit', function () {
        Media::factory()->image()->create(['optimized_with' => null]);
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.view', 'settings.edit'])->create());

        Livewire::test(MediaSettingsPage::class)
            ->assertDontSeeHtml('data-test="optimize-existing-card"');
    });

    it('hides in the browser while optimization is off in the form', function () {
        Media::factory()->image()->create(['optimized_with' => null]);

        Livewire::test(MediaSettingsPage::class)
            ->assertSeeHtml('data-test="field-media_optimize_existing"  x-show="'.e("((\$get) => (\$get('media_optimize'))"));
    });
});

it('reads the optimize-existing totals once per page load, not on every re-render', function () {
    config(['hata.media.optimize.enabled' => true]);
    DB::enableQueryLog();

    Livewire::test(MediaSettingsPage::class)->call('$refresh')->call('$refresh');

    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'fresh_size'))->count())->toBe(1);
});
