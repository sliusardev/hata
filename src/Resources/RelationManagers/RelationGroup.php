<?php

namespace Hata\Resources\RelationManagers;

use InvalidArgumentException;

/**
 * Several relation managers folded into one tab under the record (Filament's `RelationGroup`), listed in
 * `Resource::getRelations()`: the tab carries the group's label and icon, and the open member is named in the address
 * (`?relation=<relationship>`). Its badge sums its members' counts.
 */
final class RelationGroup
{
    private ?string $icon = null;

    /**
     * @param  list<class-string<RelationManager>>  $managers
     */
    private function __construct(
        public readonly string $label,
        public readonly array $managers,
    ) {}

    /**
     * @param  string  $label  a translation key or a plain text
     * @param  list<class-string<RelationManager>>  $managers
     *
     * @throws InvalidArgumentException when the group holds no manager
     */
    public static function make(string $label, array $managers): self
    {
        if ($managers === []) {
            throw new InvalidArgumentException("The relation group [{$label}] holds no manager: list at least one.");
        }

        return new self($label, $managers);
    }

    /**
     * The tab's Flux icon.
     */
    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }
}
