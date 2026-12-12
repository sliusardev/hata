<?php

namespace Hata\Models;

use Hata\Contracts\HataUser;
use Hata\Contracts\UsesMedia;
use Hata\Support\Settings\SiteLogo;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemeSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * One site setting stored by the admin. Read and written through Hata\Support\Settings\SiteSettings.
 *
 * @property string $key
 * @property mixed $value
 */
class Setting extends Model implements UsesMedia
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }

    public function mediaUsageLabel(string $field): string
    {
        if (ThemeSettings::isUsage($this, $field)) {
            return app(ThemeSettings::class)->usageLabel($this, $field);
        }

        if ($field === 'og_image') {
            return __('hata::site_settings.seo.usage');
        }

        return $field === 'logo_dark' ? __('hata::site_settings.logo.usage_dark') : __('hata::site_settings.logo.usage_light');
    }

    public function mediaUsageUrl(string $field, ?HataUser $viewer): ?string
    {
        if (ThemeSettings::isUsage($this, $field)) {
            return app(ThemeSettings::class)->usageUrl($this, $field, $viewer);
        }

        $route = $field === 'og_image' ? 'admin.pages.site-settings' : 'admin.pages.appearance-settings';

        // a site may remove a settings page: then the usage names the setting without a link
        return $viewer?->can('settings.edit') && Route::has($route) ? route($route) : null;
    }

    /**
     * Stop using a logo, the share image (`og_image`) or a theme's file setting (`theme.<key>.<name>`) whose file is
     * being deleted. Runs inside the delete's transaction; the settings cache and the config are refreshed only after
     * it commits (see SiteSettings::put()).
     */
    public function forgetMedia(string $field, int $mediaId): void
    {
        if (ThemeSettings::isUsage($this, $field)) {
            app(ThemeSettings::class)->forgetMedia($this, $field, $mediaId);

            return;
        }

        if ($field === 'og_image' && $this->key === $field && (int) $this->value === $mediaId) {
            app(SiteSettings::class)->put([$field => null]);

            return;
        }

        $variants = array_map(fn (string $variant): string => "logo_{$variant}", SiteLogo::VARIANTS);

        if (in_array($field, $variants, true) && $this->key === $field && (int) $this->value === $mediaId) {
            app(SiteSettings::class)->put([$field => null]);
        }
    }
}
