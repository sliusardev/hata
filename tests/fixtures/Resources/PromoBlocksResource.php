<?php

namespace Tests\Fixtures\Resources;

use Hata\Models\Entry;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Resources\Resources;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Test-only resource group: one list of the banners and the teasers (two block types over `entries`), each record
 * acted on through its own type.
 */
class PromoBlocksResource extends ResourceGroup
{
    public static string $model = Entry::class;

    /**
     * @var list<string>
     */
    public static array $types = ['banners', 'teasers'];

    public function members(): array
    {
        $resources = app(Resources::class);
        $members = [];

        foreach (self::$types as $key) {
            $member = $resources->find($key);

            if ($member !== null && $member->isAvailable()) {
                $members[] = $member;
            }
        }

        return $members;
    }

    public function memberFor(Model $record): ?Resource
    {
        foreach ($this->members() as $member) {
            if ($member->key() === $record->getAttribute('type')) {
                return $member;
            }
        }

        return null;
    }

    public function getEloquentQuery(): Builder
    {
        $query = $this->newModel()->newQuery();

        return $query->whereIn($query->qualifyColumn('type'), array_map(fn (Resource $member): string => $member->key(), $this->members()));
    }

    public function table(): array
    {
        return [TextColumn::make('title')];
    }

    public function modelLabel(): string
    {
        return 'Promo block';
    }

    public function pluralModelLabel(): string
    {
        return 'Promo blocks';
    }
}
