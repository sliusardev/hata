<?php

namespace Hata\Inbox;

use Hata\Hata;
use Hata\Models\InboxForm;
use Illuminate\Support\Facades\Log;

/**
 * The addresses of the forms by their keys, for `hata_form_url()`. Scoped: the keys are read once, by the first form a
 * page asks for.
 */
final class FormAddresses
{
    /**
     * @var array<string, string>|null key => code
     */
    private ?array $codes = null;

    /**
     * @var array<string, true>
     */
    private array $warned = [];

    /**
     * The address, or an empty string: while the feature `forms` is off, and, with one warning in the log, for a key no
     * form has.
     */
    public function url(string $key): string
    {
        if (Hata::features()->inactive('forms')) {
            return '';
        }

        $this->codes ??= InboxForm::query()->whereNotNull('key')->pluck('code', 'key')->all();

        if (isset($this->codes[$key])) {
            return route('form.receive', ['code' => $this->codes[$key]]);
        }

        if (! isset($this->warned[$key])) {
            $this->warned[$key] = true;
            Log::warning("hata_form_url(): no form has the key [{$key}].");
        }

        return '';
    }
}
