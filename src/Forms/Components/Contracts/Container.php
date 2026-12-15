<?php

namespace Hata\Forms\Components\Contracts;

use Hata\Forms\Components\Field;

/**
 * A schema component that holds other components and only arranges the form (Filament's layout components): its
 * fields are the form's fields as if they were listed one by one (one state, one set of rules, one Save). `Section`,
 * `Tabs` and `Tab` are containers; a later `Grid` or `Fieldset` is one more class and a view. The form core reaches
 * a container only through this contract and `Hata\Forms\Schema` (the fields, the layout, the rules, the tab paths,
 * narrowing, drawing), so a new container needs no change there.
 */
interface Container
{
    /**
     * What the container holds, in order: fields and further containers (a `Tabs` holds its `Tab`s).
     *
     * @return list<Field|Container>
     */
    public function children(): array;

    /**
     * Whether the container goes to the side column of the form (`aside()`); read at the top level only.
     */
    public function isAside(): bool;

    /**
     * The Blade view that draws the container, with its children, inside a form
     * (`hata::partials.admin.forms.section`). It gets `$container`, `$index` (its place among the components drawn
     * with it) and what `partials/admin/forms/fields` holds (`$form`, `$record`, `$context`, `$keyPrefix`, `$path`,
     * `$bare`, `$card`…); a field is drawn by `hata::partials.admin.forms.field` with `$field`, a list of components by
     * `hata::partials.admin.forms.fields` with `$groups` (`Schema::groups()`).
     */
    public function view(): string;

    /**
     * A copy of the container holding the children given, which are some of `children()` (or copies of them) keyed
     * by their place there; the container itself is left as it is (it may be declared once and narrowed per user).
     *
     * @param  array<int, Field|Container>  $children
     */
    public function withChildren(array $children): static;
}
