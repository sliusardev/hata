<?php

namespace Hata\Support\Admin\Forms;

use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;

/**
 * What one form reads from `FormCards`: the cards resolved for its target.
 *
 * @extends Registry<FormCard>
 */
final class FormCardRegistry extends Registry
{
    public function name(): string
    {
        return 'form card';
    }

    public function describe(Entry $entry): string
    {
        return $entry->isInfo()
            ? "info card [{$entry->view}] in [{$entry->area}]"
            : "extension [{$entry->extension}] in [{$entry->area}]";
    }

    /**
     * Card keys are segments of the `extensions.<key>.<field>` model path, so they hold no dots.
     */
    protected function keyPattern(): string
    {
        return '/^[a-z0-9]+([_-][a-z0-9]+)*\z/';
    }

    protected function keyProblem(): string
    {
        return 'its key is not lowercase letters and digits joined by hyphens or underscores';
    }

    protected function validate(Entry $entry): ?string
    {
        if (! $entry->isInfo() && (! class_exists((string) $entry->extension) || ! is_subclass_of((string) $entry->extension, FormExtension::class))) {
            return "its extension [{$entry->extension}] is not a class extending ".FormExtension::class;
        }

        if (! in_array($entry->area, FormCard::AREAS, true)) {
            return "its area [{$entry->area}] is not top, main, side-top, side or modal";
        }

        return null;
    }
}
