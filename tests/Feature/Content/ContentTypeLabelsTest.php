<?php

use Hata\Content\ContentType;
use Hata\Content\Types\PagesType;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Tests\Fixtures\ProductsType;

it('reads a site type\'s labels from the site\'s translations', function () {
    $type = new class extends ContentType
    {
        public function key(): string
        {
            return 'products';
        }

        public function icon(): string
        {
            return 'shopping-bag';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'products';
        }
    };

    trans()->addLines(['hata_content.types.products.label' => 'Products'], 'en');

    expect($type->translationPrefix())->toBe('')
        ->and($type->label())->toBe('Products');
});

it('reads kit type labels from hata::', function () {
    $type = new PagesType;

    expect($type->translationPrefix())->toBe('hata::')
        ->and($type->label())->toBe(__('hata::content.types.pages.label'))
        ->and($type->label())->not->toContain('content.types');
});

it('reads a module type\'s labels and permissions from the module\'s prefix', function () {
    $type = new class extends ContentType
    {
        public function key(): string
        {
            return 'orders';
        }

        public function icon(): string
        {
            return 'shopping-cart';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'orders';
        }

        public function translationPrefix(): string
        {
            return 'shop::';
        }
    };

    trans()->addLines(['content.types.orders.label' => 'Orders'], 'en', 'shop');

    expect($type->translationGroup('content'))->toBe('shop::content')
        ->and($type->translationGroup('permissions'))->toBe('shop::permissions')
        ->and($type->label())->toBe('Orders');
});

it('registers a site type\'s permission group under hata_permissions', function () {
    app(ContentTypes::class)->register(new ProductsType);

    expect(app(PermissionRegistry::class)->groupLabelKey('products'))->toBe('hata_permissions.groups.products')
        ->and(app(PermissionRegistry::class)->permissionLabelKey('products.view'))->toBe('hata_permissions.items.products.view');
});
