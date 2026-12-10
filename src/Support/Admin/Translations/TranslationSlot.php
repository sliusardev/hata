<?php

namespace Hata\Support\Admin\Translations;

use Hata\Support\Localization\Language;

/**
 * One language of a record's group of translations, ready to draw: the translation chips
 * (`partials.admin.translations.chips`) and the form's language card (`partials.admin.translations.rows`). It knows
 * nothing of where the records live: the page that builds it hands over the addresses and the rights.
 *
 * - `state`: `this` (the record the line belongs to), `published`, `draft`, `scheduled` (a live translation),
 *   `trashed` (in the trash), `missing` (none);
 * - `active`: the language is switched on (a switched-off one is dimmed);
 * - `title`, `editUrl`: the translation's title and its form (live or trashed);
 * - `createUrl`, `copyUrl`: a new translation as an empty form, and as a copy of the source (both or either may be
 *   null: without the right to create, or with nothing to copy from);
 * - `canChoose`: "Choose" an existing record for a missing language; `canUnlink`: "Unlink" a live translation;
 * - `key`: the translation's key, which "Unlink" hands to the page's `confirmUnlink()`.
 */
final readonly class TranslationSlot
{
    public const array STATES = ['this', 'published', 'draft', 'scheduled', 'trashed', 'missing'];

    public function __construct(
        public Language $language,
        public string $state,
        public bool $active,
        public ?string $title = null,
        public ?string $editUrl = null,
        public ?string $createUrl = null,
        public ?string $copyUrl = null,
        public bool $canChoose = false,
        public bool $canUnlink = false,
        public int|string|null $key = null,
    ) {}

    /**
     * A live translation (published, draft or scheduled).
     */
    public function isLive(): bool
    {
        return in_array($this->state, ['published', 'draft', 'scheduled'], true);
    }
}
