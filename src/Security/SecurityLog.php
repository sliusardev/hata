<?php

namespace Hata\Security;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Inbox\MaskedIp;
use Hata\Models\SecurityEvent;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes the security events. A table that cannot be written costs nobody the page: the application's log says so.
 */
final class SecurityLog
{
    /**
     * One more of what visitors repeat: a row an hour for a kind and an address, counted up on the row itself, so an
     * attack adds rows by the hour and not by the request.
     */
    public function count(SecurityEventType $type, ?string $ip): void
    {
        $this->write($type, function () use ($type, $ip): void {
            $key = ['type' => $type->value, 'ip' => self::address($ip), 'hour' => now()->startOfHour()];
            $row = SecurityEvent::query()->where($key)->toBase();
            $more = fn (): int => $row->increment('count', 1, ['last_at' => now()]);

            if ($more() === 0) {
                // two first ones at once meet in the unique index, and both are counted
                SecurityEvent::query()->insertOrIgnore([...$key, 'count' => 0, 'last_at' => now()]);
                $more();
            }
        });
    }

    /**
     * What somebody did, or a command (no user): a row of its own.
     *
     * @param  array<string, mixed>  $data
     */
    public function add(SecurityEventType $type, ?HataUser $by, array $data = []): void
    {
        $this->write($type, fn () => SecurityEvent::query()->create([
            'type' => $type,
            'user_id' => $by?->getKey(),
            'data' => $data === [] ? null : $data,
            'last_at' => now(),
        ]));
    }

    /**
     * A visitor's address as the security tables hold it, empty for none. An IPv6 visitor is its /64: one who changes address with every request would add a row with each.
     */
    public static function address(?string $ip): string
    {
        $visitor = MaskedIp::visitor($ip);

        return str_contains($visitor, ':') ? $visitor.'/64' : $visitor;
    }

    private function write(SecurityEventType $type, Closure $write): void
    {
        try {
            $write();
        } catch (Throwable $exception) {
            // never the exception's own text: it may hold the store's address and password
            Log::warning('A security event could not be written.', ['type' => $type->value, 'exception' => $exception::class]);
        }
    }
}
