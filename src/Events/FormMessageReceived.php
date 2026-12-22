<?php

namespace Hata\Events;

use Hata\Models\InboxMessage;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A visitor's message to a public form is stored: for the site's own code (a customer record, a CRM). Dispatched once,
 * after the response is sent; a listener that throws is reported and costs nothing else. Not for a caught bot, and not
 * when a message is taken out of the spam. `$message->form->key` says which form.
 */
final class FormMessageReceived
{
    use Dispatchable;

    public function __construct(public readonly InboxMessage $message) {}
}
