<?php

namespace Tests\Fixtures;

use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Pages\SettingsPage;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\Settings\SiteSettings;

/**
 * Test-only settings page, as a site or module would add one to the Site settings cluster: a plain field
 * (`shop_currency` over `shop.currency`) and an encrypted secret (`shop_api_token` over `shop.token`), behind its own
 * permission `shop.settings`. Key `shop-settings`, served at `<admin>/settings/shop`.
 */
class ShopSettingsPage extends SettingsPage
{
    /**
     * What a module does in its provider's boot(): define the keys, register the permission and add the page.
     * Permissions still need `hata:permissions-sync` (or `seedRolesAndPermissions()`) afterwards.
     */
    public static function register(): void
    {
        app(SiteSettings::class)
            ->define('shop_currency', 'shop.currency')
            ->define('shop_api_token', 'shop.token', encrypted: true);

        app(PermissionRegistry::class)->register('shop', ['settings']);

        Hata::pages()->add(self::class);
    }

    public function title(): string
    {
        return 'Shop';
    }

    public function navigationIcon(): string
    {
        return 'shopping-cart';
    }

    public function navigationSort(): int
    {
        return 80;
    }

    public function permission(): ?string
    {
        return 'shop.settings';
    }

    public function form(): array
    {
        return [
            Section::make('Prices')->schema([
                TextInput::make('shop_currency')->label('Currency')->required()->rules(['size:3']),
            ]),
            Section::make('Payment provider')->schema([
                TextInput::make('shop_api_token')->label('API token')->password()->revealable(),
            ]),
        ];
    }
}
