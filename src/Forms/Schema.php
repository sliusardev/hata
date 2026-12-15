<?php

namespace Hata\Forms;

use Closure;
use Hata\Forms\Components\Contracts\Container;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use InvalidArgumentException;

/**
 * The one walk over a form's components (fields and `Container`s, nested to any depth): the fields in order, the
 * containers, the cards of a column, the tab paths, narrowing and renaming. Everything that reads a form's tree goes
 * through here (`Form`, `Tab`, `SettingsPage`, `ContentType`, `ContentTypes`), so a new container class needs no
 * change to it. In memory: no query.
 */
final class Schema
{
    /**
     * Every field of the components, in order, those of every container (nested ones too) in their place.
     *
     * @param  array<Field|Container>  $components
     * @return list<Field>
     */
    public static function fields(array $components): array
    {
        $fields = [];

        foreach ($components as $item) {
            if ($item instanceof Field) {
                $fields[] = $item;

                continue;
            }

            foreach (self::fields($item->children()) as $field) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * Every container of the components, outer before inner, in order.
     *
     * @param  array<Field|Container>  $components
     * @return list<Container>
     */
    public static function containers(array $components): array
    {
        $containers = [];

        foreach ($components as $item) {
            if ($item instanceof Container) {
                $containers = [...$containers, $item, ...self::containers($item->children())];
            }
        }

        return $containers;
    }

    /**
     * Whether any of the components (at the top level) is a container.
     *
     * @param  array<Field|Container>  $components
     */
    public static function hasContainer(array $components): bool
    {
        return array_any($components, fn (Field|Container $item): bool => $item instanceof Container);
    }

    /**
     * Whether the component goes to the side column (`aside()`).
     */
    public static function isAside(Field|Container $item): bool
    {
        return $item instanceof Field ? $item->isAside : $item->isAside();
    }

    /**
     * The component as a message names it: a field's name, a container's label key, else its class.
     */
    public static function nameOf(Field|Container $item): string
    {
        if ($item instanceof Field) {
            return $item->name;
        }

        $label = property_exists($item, 'labelKey') ? $item->labelKey : null;

        return is_string($label) ? $label : $item::class;
    }

    /**
     * The cards of a list of components, as a column of a form draws them: each container is one (`container`, with
     * every field it holds in `fields`), and the fields between containers share one without a container.
     *
     * @param  array<Field|Container>  $components
     * @return list<array{container: Container|null, fields: list<Field>}>
     */
    public static function groups(array $components): array
    {
        $groups = [];
        $loose = [];

        foreach ($components as $item) {
            if ($item instanceof Field) {
                $loose[] = $item;

                continue;
            }

            if ($loose !== []) {
                $groups[] = ['container' => null, 'fields' => $loose];
                $loose = [];
            }

            $groups[] = ['container' => $item, 'fields' => self::fields([$item])];
        }

        if ($loose !== []) {
            $groups[] = ['container' => null, 'fields' => $loose];
        }

        return $groups;
    }

    /**
     * Each field inside tabs, by name, with the ids of the tabs it sits in, outer to inner (`['price' => ['prices']]`,
     * `['d' => ['y', 'z']]`); a field outside every tab is not listed.
     *
     * @param  array<Field|Container>  $components
     * @param  list<string>  $outer  the ids of the tabs the components sit in
     * @return array<string, list<string>>
     */
    public static function tabPaths(array $components, array $outer = []): array
    {
        $paths = [];

        foreach ($components as $item) {
            if ($item instanceof Field) {
                if ($outer !== []) {
                    $paths[$item->name] = $outer;
                }

                continue;
            }

            if ($item instanceof Tabs) {
                $ids = $item->ids();

                foreach ($item->tabs as $index => $tab) {
                    $paths = [...$paths, ...self::tabPaths($tab->children(), [...$outer, $ids[$index]])];
                }

                continue;
            }

            $paths = [...$paths, ...self::tabPaths($item->children(), $outer)];
        }

        return $paths;
    }

    /**
     * The component as a form keeps it, or null when it is dropped: a field `$keep` refuses is dropped (each kept one
     * goes through `$check`), a container keeps what is left of its children (a copy when something went,
     * `Container::withChildren()`), and one that held something but is left empty goes too (bottom-up). For a page
     * that leaves fields out of its own form before it is built (`SettingsPage`) and for the form's own layout.
     *
     * @param  Closure(Field): bool  $keep
     * @param  Closure(Field): void  $check
     */
    public static function narrow(Field|Container $item, Closure $keep, Closure $check): Field|Container|null
    {
        if ($item instanceof Field) {
            if (! $keep($item)) {
                return null;
            }

            $check($item);

            return $item;
        }

        $children = $item->children();
        $kept = [];

        foreach ($children as $index => $child) {
            $narrowed = self::narrow($child, $keep, $check);

            if ($narrowed !== null) {
                $kept[$index] = $narrowed;
            }
        }

        if ($kept === [] && $children !== []) {
            return null;
        }

        return array_values($kept) === $children ? $item : $item->withChildren($kept);
    }

    /**
     * The components with every field replaced by what `$map` gives for it (a content type's own field renamed into
     * the JSON column that stores it), each container rebuilt around its mapped children (a copy: the declared one
     * stays as it is).
     *
     * @param  array<Field|Container>  $components
     * @param  Closure(Field): Field  $map
     * @return list<Field|Container>
     */
    public static function map(array $components, Closure $map): array
    {
        $mapped = [];

        foreach ($components as $item) {
            $mapped[] = $item instanceof Field ? $map($item) : $item->withChildren(self::map($item->children(), $map));
        }

        return $mapped;
    }

    /**
     * Refuses what a list of components may not hold: anything that is neither a field nor a container, and a `Tab`
     * outside `Tabs`. `$owner` starts the message (`A resource form`, `The tab [Prices]`).
     *
     * @param  array<mixed>  $components
     * @return list<Field|Container>
     *
     * @throws InvalidArgumentException
     */
    public static function components(array $components, string $owner): array
    {
        $list = [];

        foreach ($components as $component) {
            if ((! $component instanceof Field && ! $component instanceof Container) || $component instanceof Tab) {
                throw new InvalidArgumentException("{$owner} holds fields, sections and tabs only, not [".get_debug_type($component).'].');
            }

            $list[] = $component;
        }

        return $list;
    }
}
