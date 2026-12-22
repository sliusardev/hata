<?php

namespace Hata\Livewire\Admin\Settings\Concerns;

use Hata\Forms\Form;
use Hata\Support\Localization\ContentLocales;

/**
 * Settings with a text per content language: the form has the active languages only, and the others' texts are kept.
 */
trait KeepsTextsPerLanguage
{
    protected function makeForm(): Form
    {
        return parent::makeForm()->languagesUsing(fn (): array => app(ContentLocales::class)->active());
    }

    /**
     * A per-language map stored at the config path with the active languages' texts replaced by the given ones (a
     * blank one removed) and the others' kept; null when none is left.
     *
     * @return array<string, string>|null
     */
    private function perLanguage(string $config, mixed $given): ?array
    {
        $stored = config($config);
        $merged = is_array($stored) ? $stored : [];

        foreach (app(ContentLocales::class)->active() as $language) {
            unset($merged[$language->code]);

            $text = is_array($given) ? trim((string) ($given[$language->code] ?? '')) : '';

            if ($text !== '') {
                $merged[$language->code] = $text;
            }
        }

        return $merged === [] ? null : $merged;
    }
}
