<?php

namespace Hata\Inbox\Channels;

use Hata\Inbox\DeliveryFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * How a channel talks to another server: ten seconds, no redirects, and no address in what a failure says.
 */
final class OutgoingRequest
{
    private const int TIMEOUT_SECONDS = 10;

    public static function make(): PendingRequest
    {
        return Http::timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::TIMEOUT_SECONDS)
            ->withUserAgent('Hata')
            ->withOptions(['allow_redirects' => false]);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws DeliveryFailed when there is no answer, or the other side asks to wait (429)
     */
    public static function post(PendingRequest $request, string $url, array $data = []): Response
    {
        try {
            $response = $request->post($url, $data);
        } catch (ConnectionException) {
            // its text holds the address
            throw new DeliveryFailed('hata::inbox.errors.unreachable');
        }

        if ($response->status() === 429) {
            // in the header, or where Telegram puts it
            $wait = $response->header('Retry-After') ?: $response->json('parameters.retry_after');

            throw new DeliveryFailed('hata::inbox.errors.busy', 429, retryAfter: is_numeric($wait) ? (int) $wait : null);
        }

        return $response;
    }
}
