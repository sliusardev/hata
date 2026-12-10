<?php

namespace Hata\Resources;

use Hata\Support\Localization\ContentLocales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes an existing table with rows translatable. A site's migration adds the columns nullable
 * (`$table->translatable(nullable: true)`), calls `fill()`, then makes `locale` and `translation_group` not null in a
 * second step (`->change()`), so every existing row becomes a record of one language in a group of its own.
 */
class Translations
{
    /**
     * Gives every row of the table without a `translation_group` a new ULID and, where it has none, the language
     * (by default the site's default content language): 500 rows per chunk by `id`, each chunk in a transaction.
     * Rows that already have a group are left as they are, so the call may be repeated.
     */
    public static function fill(string $table, ?string $locale = null): void
    {
        $locale ??= app(ContentLocales::class)->defaultCode();

        DB::table($table)
            ->where(fn ($query) => $query->whereNull('translation_group')->orWhere('translation_group', ''))
            ->select(['id', 'locale'])
            ->chunkById(500, function ($rows) use ($table, $locale): void {
                DB::transaction(function () use ($rows, $table, $locale): void {
                    foreach ($rows as $row) {
                        DB::table($table)->where('id', $row->id)->update([
                            'translation_group' => (string) Str::ulid(),
                            'locale' => is_string($row->locale) && $row->locale !== '' ? $row->locale : $locale,
                        ]);
                    }
                });
            });
    }
}
