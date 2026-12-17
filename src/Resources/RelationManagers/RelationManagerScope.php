<?php

namespace Hata\Resources\RelationManagers;

/**
 * The calls of `Hata::relations('<resource key>')`: managers a module adds to a resource it does not own, and managers
 * it removes by relationship name, recorded in call order and applied after the resource's own `getRelations()`.
 */
final class RelationManagerScope
{
    public function __construct(private readonly RelationManagerRegistry $registry, private readonly string $resource) {}

    /**
     * Adds a manager (or a group of managers) after the resource's own tabs.
     *
     * @param  class-string<RelationManager>|RelationGroup  $manager
     */
    public function add(string|RelationGroup $manager): self
    {
        $this->registry->record($this->resource, 'add', $manager);

        return $this;
    }

    /**
     * Removes the manager of the relationship, wherever it is listed (a group's member included; a group left empty
     * is dropped).
     */
    public function remove(string $relationship): self
    {
        $this->registry->record($this->resource, 'remove', $relationship);

        return $this;
    }
}
