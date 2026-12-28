<?php

namespace Tests\Fixtures\Resources;

use Closure;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Public pages in a tree at `/catalog/<parent…>/<slug>` (`/kataloh/…` in Ukrainian). Not registered by default: the
 * tests register it.
 */
class CatalogSectionResource extends Resource
{
    public static string $model = CatalogSection::class;

    /**
     * What a test runs in `beforeSave()` and `beforeCreate()` (a site's hook that changes the record), or null.
     *
     * @var (Closure(Model): void)|null
     */
    public static ?Closure $savingUsing = null;

    /**
     * What a test narrows the records of a section's page with, or null.
     *
     * @var (Closure(Builder<Model>): Builder<Model>)|null
     */
    public static ?Closure $filteringUsing = null;

    public function filterPublicRecords(Builder $query, Model $record): Builder
    {
        return static::$filteringUsing === null ? $query : (static::$filteringUsing)($query);
    }

    public function beforeCreate(Model $record, array $data): void
    {
        $this->beforeSave($record, $data);
    }

    public function beforeSave(Model $record, array $data): void
    {
        if (static::$savingUsing !== null) {
            (static::$savingUsing)($record);
        }
    }

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Select::make('parent_id')->relationship('parent', 'name'),
            TextInput::make('position')->numeric()->shared(),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->sortable(),
        ];
    }

    public function publicAddress(): ?PublicAddress
    {
        return PublicAddress::base(['en' => 'catalog', 'uk' => 'kataloh'])->nestedIn('parent');
    }
}
