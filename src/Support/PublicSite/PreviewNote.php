<?php

namespace Hata\Support\PublicSite;

use Carbon\CarbonInterface;
use Hata\Enums\EntryState;

/**
 * Why a page is shown only to an editor, as the words of its preview strip (`previewNote`, which
 * `hata::partials.site.preview-strip` prints): a public record in a language that is switched off, a scheduled record
 * (with its moment in the site's timezone), or a draft. Null for a page every visitor sees. A content record's and a
 * resource record's alike; a record that is not `Publishable` (no state) counts as published.
 */
final class PreviewNote
{
    public static function for(bool $preview, bool $languageOff, ?EntryState $state, ?CarbonInterface $publishedAt): ?string
    {
        if (! $preview) {
            return null;
        }

        $state ??= EntryState::Published;

        return match (true) {
            $languageOff && $state === EntryState::Published => __('hata::content.public.language_off'),
            $state === EntryState::Scheduled && $publishedAt !== null => __('hata::content.public.scheduled', ['date' => $publishedAt->copy()->setTimezone((string) config('hata.panel.timezone'))->isoFormat('LLL')]),
            default => __('hata::content.public.draft'),
        };
    }
}
