<?php

namespace Hata\Analytics;

use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;

/**
 * The registry of trackers (`Hata::trackers()`): Hata's own three (`BuiltInTrackers`), which follow Site settings →
 * Analytics, and those a site or a module adds in code. Bound as a singleton; what is on is asked on each page.
 *
 * @extends Registry<Tracker>
 */
final class Trackers extends Registry
{
    public function name(): string
    {
        return 'tracker';
    }

    public function describe(Entry $entry): string
    {
        return $entry->isOn() ? 'on, script ['.($entry->scriptUrl() ?? 'none').']' : 'off';
    }

    /**
     * The trackers that are on, in the order they load.
     *
     * @return list<Tracker>
     */
    public function active(): array
    {
        return array_values(array_filter($this->all(), fn (Tracker $tracker): bool => $tracker->isOn()));
    }

    protected function validate(Entry $entry): ?string
    {
        $url = $entry->scriptUrl();

        return $url !== null && preg_match('~^https://[^/\s?#]+(?:[/?#]\S*)?\z~i', $url) !== 1
            ? 'its script is not an https:// address'
            : null;
    }
}
