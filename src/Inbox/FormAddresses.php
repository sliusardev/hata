<?php

namespace Hata\Inbox;

use Hata\Contracts\BotCheck;
use Hata\Hata;
use Hata\Models\InboxForm;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;

/**
 * The forms by their keys, for `hata_form_url()` and `@hataBotCheck`. Scoped: they are read once, by the first form a
 * page asks for.
 */
final class FormAddresses
{
    /**
     * @var Collection<array-key, InboxForm>|null by key
     */
    private ?Collection $forms = null;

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

        if (($form = $this->form($key)) !== null) {
            return $form->url();
        }

        if (! isset($this->warned[$key])) {
            $this->warned[$key] = true;
            Log::warning("hata_form_url(): no form has the key [{$key}].");
        }

        return '';
    }

    /**
     * The check for robots inside the form's HTML; nothing when the form does not ask for it.
     */
    public function botCheck(string $key): Htmlable
    {
        return Hata::features()->active('forms') && $this->form($key)?->bot_check === true
            ? app(BotCheck::class)->widget('form')
            : new HtmlString('');
    }

    private function form(string $key): ?InboxForm
    {
        $this->forms ??= InboxForm::query()->whereNotNull('key')->get()->keyBy('key');

        return $this->forms->get($key);
    }
}
