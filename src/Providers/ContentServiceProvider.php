<?php

namespace Hata\Providers;

use Hata\Contracts\AdminUser;
use Hata\Models\Entry;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminMenuItem;
use Hata\Support\Content\ContentType;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\Types\PagesType;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ContentServiceProvider extends ServiceProvider
{
    /**
     * The order of the "Blocks" menu entry in the Content group: after the content types (100 on), before the media
     * library (900).
     */
    public const int BLOCKS_ORDER = 800;

    /**
     * Binds the registry with the types listed in `config/hata.php` → `types`, in that order. A config cache
     * built before the list existed has no such key; the site then keeps its pages instead of losing every type.
     */
    public function register(): void
    {
        $this->app->singleton(ContentTypes::class, function (): ContentTypes {
            $types = new ContentTypes($this->app->make(PermissionRegistry::class));

            /** @var list<class-string<ContentType>> $classes */
            $classes = config('hata.content.types') ?? [PagesType::class];

            foreach ($classes as $class) {
                $types->register($this->app->make($class));
            }

            return $types;
        });
    }

    /**
     * Builds the registry, so the kit's types have registered their permissions before anything (such as
     * `permissions:sync`) reads them. A type registered later registers its own.
     */
    public function boot(): void
    {
        $this->app->make(ContentTypes::class);

        $this->app->make(AdminMenu::class)->lazy(fn (): array => $this->menuItems());
    }

    /**
     * The sidebar's content items: each active routable type, then the taxonomies that classify it (a taxonomy shows once,
     * nested under its first type). Worked out per render, because the registry and the on/off switch can change
     * after boot; a type shows to those who may list it.
     *
     * @return list<AdminMenuItem>
     */
    private function menuItems(): array
    {
        $registry = $this->app->make(ContentTypes::class);
        $placed = [];

        foreach ($registry->active() as $type) {
            // A taxonomy shows under its type; a block type is never an item of the group.
            if ($type->isTaxonomy() || ! $type->routable()) {
                continue;
            }

            $placed[$type->key()] = [$type, null];

            foreach ($registry->taxonomiesOf($type->key()) as $taxonomy) {
                $placed[$taxonomy->key()] ??= [$taxonomy, $type->key()];
            }
        }

        $items = [];
        $order = 100;

        foreach ($placed as [$type, $parent]) {
            $items[] = new AdminMenuItem(
                key: 'content.'.$type->key(),
                label: $type->pluralLabel(),
                icon: $type->icon(),
                route: 'admin.content.index',
                permission: fn (AdminUser $user): bool => Gate::forUser($user)->allows('admin.access')
                    && Gate::forUser($user)->allows('viewAny', [Entry::class, $type->key()]),
                group: 'content',
                order: $order++,
                activePattern: 'admin.content.*',
                parent: $parent === null ? null : 'content.'.$parent,
                routeParameters: ['type' => $type->key()],
            );
        }

        return [...$items, ...$this->blockMenuItems($registry)];
    }

    /**
     * The "Blocks" entry, after the content types (a parent leading to the Positions page, shown to those who may list
     * at least one active block type), with "Positions" as its first child and each active block type after it, shown
     * to those who may list it. None while every block type is off.
     *
     * @return list<AdminMenuItem>
     */
    private function blockMenuItems(ContentTypes $registry): array
    {
        $blockTypes = $registry->blocks();

        if ($blockTypes === []) {
            return [];
        }

        // The answers are remembered per user for this build of the menu only (the closures are made anew each time
        // the menu is built, so nothing outlives the request): "Blocks", "Positions" and each type ask the same.
        $listed = [];
        $mayList = function (AdminUser $user, ContentType $type) use (&$listed): bool {
            return $listed[$user->id][$type->key()]
                ??= Gate::forUser($user)->allows('viewAny', [Entry::class, $type->key()]);
        };

        $listsOne = [];
        $mayListOne = function (AdminUser $user) use (&$listsOne, $blockTypes, $mayList): bool {
            return $listsOne[$user->id] ??= Gate::forUser($user)->allows('admin.access')
                && array_any($blockTypes, fn (ContentType $type): bool => $mayList($user, $type));
        };

        $items = [
            new AdminMenuItem(
                key: 'blocks',
                label: 'hata::navigation.blocks',
                icon: 'rectangle-group',
                route: 'admin.blocks.positions',
                permission: $mayListOne,
                group: 'content',
                order: self::BLOCKS_ORDER,
                // never the current item itself (a name no route has): its first child, Positions, is
                activePattern: 'admin.blocks',
            ),
            new AdminMenuItem(
                key: 'blocks.positions',
                label: 'hata::blocks.positions.menu',
                icon: 'squares-2x2',
                route: 'admin.blocks.positions',
                permission: $mayListOne,
                group: 'content',
                order: self::BLOCKS_ORDER + 1,
                parent: 'blocks',
            ),
        ];

        foreach ($blockTypes as $index => $type) {
            $items[] = new AdminMenuItem(
                key: 'content.'.$type->key(),
                label: $type->pluralLabel(),
                icon: $type->icon(),
                route: 'admin.content.index',
                permission: fn (AdminUser $user): bool => Gate::forUser($user)->allows('admin.access') && $mayList($user, $type),
                group: 'content',
                order: self::BLOCKS_ORDER + 2 + $index,
                activePattern: 'admin.content.*',
                parent: 'blocks',
                routeParameters: ['type' => $type->key()],
            );
        }

        return $items;
    }
}
