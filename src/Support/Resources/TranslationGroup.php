<?php

namespace Hata\Support\Resources;

use Illuminate\Database\Eloquent\Model;

/**
 * The rows of one group of translations of a resource's records, as `ResourceTranslations::load()` read them: every
 * row (trashed ones too), and which of them the resource's `getEloquentQuery()` hides.
 */
final readonly class TranslationGroup
{
    /**
     * @param  list<Model>  $rows
     * @param  array<string, true>  $hidden  keys of the rows the resource's query hides
     */
    public function __construct(public array $rows, private array $hidden) {}

    /**
     * The column that links a model's translations (`Translatable::translationGroupColumn()`): `translation_group`
     * for a model without the trait.
     */
    public static function column(Model $model): string
    {
        return method_exists($model, 'translationGroupColumn') ? (string) $model->translationGroupColumn() : 'translation_group';
    }

    /**
     * The group's row in the language, if any (the unique index allows only one, trashed ones counted).
     */
    public function in(string $locale): ?Model
    {
        foreach ($this->rows as $row) {
            if ($row->getAttribute('locale') === $locale) {
                return $row;
            }
        }

        return null;
    }

    public function hides(Model $row): bool
    {
        return isset($this->hidden[(string) $row->getKey()]);
    }

    /**
     * How many rows the group has (trashed ones too), for "Unlink this record", which needs another.
     */
    public function count(): int
    {
        return count($this->rows);
    }
}
