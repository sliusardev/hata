<?php

namespace Hata\Payments;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For a provider that calls the site when something changes. Without it the state is only asked for (`status()`).
 */
interface ReceivesNotices
{
    /**
     * What the call says, once it is proven to be the service's own: by its signature, or by asking the service's API.
     * Null for a message that changes nothing.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws PaymentFailed when it is not proven
     */
    public function notice(Request $request, array $settings): ?Notice;

    /**
     * The answer the service waits for.
     *
     * @param  array<string, mixed>  $settings
     */
    public function acknowledge(Notice $notice, array $settings): Response;
}
