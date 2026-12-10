<?php

namespace Hata\Support\Content;

use Hata\Models\Entry;
use Hata\Support\Admin\Translations\TranslationSlot;
use Hata\Support\Localization\Language;

/**
 * The translation slots of a content record's group, for the chips (list, form header, block positions) and the
 * form's language card. Works on the records the page already loaded: no query is made here.
 */
final class EntryTranslationSlots
{
    /**
     * @param  list<Language>  $languages  every language added to the site
     * @param  iterable<Entry>  $records  the group's live records (id, locale, title, status, published_at)
     * @param  iterable<Entry>  $trashed  the group's trashed records (without them a trashed translation is missing)
     * @param  list<string>  $activeCodes  the codes of the switched-on languages
     * @param  ?string  $current  the language of the record the slots belong to (state `this`), or null
     * @param  ?int  $fromId  the record a new translation starts from (`from`), or null (no create links)
     * @param  bool  $canCreate  whether the actor may create a translation
     * @param  bool  $canLink  whether the actor may choose an existing record or unlink one
     * @return list<TranslationSlot>
     */
    public static function for(
        string $type,
        array $languages,
        iterable $records,
        iterable $trashed,
        array $activeCodes,
        ?string $current,
        ?int $fromId,
        bool $canCreate,
        bool $canLink = false,
    ): array {
        $byLocale = collect($records)->keyBy('locale');
        $trashedByLocale = collect($trashed)->keyBy('locale');
        $slots = [];

        foreach ($languages as $language) {
            $code = $language->code;
            $active = in_array($code, $activeCodes, true);
            $record = $byLocale->get($code);

            if ($code === $current) {
                $slots[] = new TranslationSlot($language, 'this', $active, $record?->title, key: $record?->id);

                continue;
            }

            if ($record !== null) {
                $slots[] = new TranslationSlot(
                    $language,
                    strtolower($record->state()->name),
                    $active,
                    $record->title,
                    route('admin.content.edit', ['type' => $type, 'entry' => $record->id]),
                    canUnlink: $canLink,
                    key: $record->id,
                );

                continue;
            }

            $binned = $trashedByLocale->get($code);

            if ($binned !== null) {
                $slots[] = new TranslationSlot(
                    $language,
                    'trashed',
                    $active,
                    $binned->title,
                    route('admin.content.edit', ['type' => $type, 'entry' => $binned->id]),
                    key: $binned->id,
                );

                continue;
            }

            $create = $canCreate && $fromId !== null;

            $slots[] = new TranslationSlot(
                $language,
                'missing',
                $active,
                createUrl: $create ? route('admin.content.create', ['type' => $type, 'from' => $fromId, 'locale' => $code]) : null,
                copyUrl: $create ? route('admin.content.create', ['type' => $type, 'from' => $fromId, 'locale' => $code, 'copy' => 1]) : null,
                canChoose: $canLink,
            );
        }

        return $slots;
    }
}
