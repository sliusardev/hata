<?php

namespace Tests\Fixtures\Resources;

use Hata\Contracts\HataUser;
use Hata\Resources\PublicAddress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The catalogue's sections as a flat list put in order by hand. A section named "Hidden" is not the user's to see,
 * and one named "Fixed" not theirs to edit. Not registered by default: the tests register it.
 */
class OrderedSectionResource extends CatalogSectionResource
{
    public function key(): string
    {
        return 'ordered-sections';
    }

    public function publicAddress(): ?PublicAddress
    {
        return null;
    }

    public function reorderable(): ?string
    {
        return 'position';
    }

    public function defaultSort(): array
    {
        return ['position', 'asc'];
    }

    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('name', '!=', 'Hidden');
    }

    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        return parent::can($action, $user, $record) && ! ($action === 'edit' && $record?->getAttribute('name') === 'Fixed');
    }
}
