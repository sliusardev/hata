<?php

namespace Hata\Security;

use DateTimeInterface;
use Hata\Contracts\HataUser;
use Hata\Models\BlockedAddress;
use Hata\Models\Setting;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The addresses the site refuses (docs/specs/security.md, "Blocked addresses"). The table is the truth; a request reads a
 * copy kept among the site's settings, which it has read already, so a page costs no query for it.
 */
final class Blocklist
{
    public const string SETTING = 'security_blocklist';

    /**
     * The widest networks: a wider one is somebody's whole country.
     */
    private const int WIDEST_IPV4 = 16;

    private const int WIDEST_IPV6 = 32;

    public function __construct(private readonly SiteSettings $settings, private readonly SecurityLog $log) {}

    /**
     * Whether the address is refused. What cannot be read refuses nobody.
     */
    public function has(?string $ip): bool
    {
        try {
            $blocks = $this->settings->value(self::SETTING);

            if (! is_array($blocks) || $blocks === [] || ($address = Network::parse((string) $ip)) === null) {
                return false;
            }

            // one look per length a network may have, however many are blocked
            for ($prefix = $address->prefix; $prefix >= self::widest($address); $prefix--) {
                $until = $blocks[(string) $address->within($prefix)] ?? null;

                if (is_int($until) && ($until === 0 || $until > now()->getTimestamp())) {
                    return true;
                }
            }
        } catch (Throwable $exception) {
            // never the exception's own text: it may hold the store's address and password
            Log::warning('The blocked addresses could not be read.', ['exception' => $exception::class]);
        }

        return false;
    }

    /**
     * Blocks a network, or gives the one blocked already a new term and reason.
     *
     * @param  string|null  $ownIp  the address of who blocks: never blocked
     * @param  string|null  $serverIp  the server's own: neither is this nor the loopback
     *
     * @throws AddressRefused
     */
    public function add(string $network, ?string $reason, ?DateTimeInterface $until, ?HataUser $by, ?string $ownIp = null, ?string $serverIp = null): BlockedAddress
    {
        $refused = Network::parse($network) ?? throw new AddressRefused('hata::security.blocked.errors.invalid');
        $covers = fn (?string $ip): bool => ($address = Network::parse((string) $ip)) !== null && $refused->contains($address);

        if ($refused->prefix < self::widest($refused)) {
            throw new AddressRefused('hata::security.blocked.errors.wide');
        }

        if ($covers($ownIp)) {
            throw new AddressRefused('hata::security.blocked.errors.own');
        }

        if ($covers($serverIp) || $covers('127.0.0.1') || $covers('::1')) {
            throw new AddressRefused('hata::security.blocked.errors.server');
        }

        $row = $this->changing(fn (): BlockedAddress => BlockedAddress::query()->updateOrCreate(
            ['network' => (string) $refused],
            ['reason' => $reason, 'until' => $until, 'user_id' => $by?->getKey()],
        ));
        $this->log->add(SecurityEventType::AddressBlocked, $by, ['network' => (string) $refused]);

        return $row;
    }

    public function remove(BlockedAddress $address, ?HataUser $by): void
    {
        if ($this->changing(fn (): bool => $address->delete() === true)) {
            $this->log->add(SecurityEventType::AddressUnblocked, $by, ['network' => $address->network]);
        }
    }

    /**
     * Removes every block that covers the address or the network, and gives them.
     *
     * @return Collection<int, BlockedAddress>
     */
    public function unblock(Network $address): Collection
    {
        $blocks = BlockedAddress::active()->get()->filter(fn (BlockedAddress $block): bool => Network::parse($block->network)?->contains($address) === true)->values();
        $blocks->each(fn (BlockedAddress $block) => $this->remove($block, null));

        return $blocks;
    }

    /**
     * Deletes the blocks that have ended.
     */
    public function prune(): void
    {
        if (BlockedAddress::query()->where('until', '<=', now())->exists()) {
            $this->changing(fn () => BlockedAddress::query()->where('until', '<=', now())->toBase()->delete());
        }
    }

    /**
     * Changes the table and writes the copy anew. The copy's row is locked first, so of two admins the second writes a copy
     * that holds the first one's change.
     *
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     */
    private function changing(callable $change): mixed
    {
        return DB::transaction(function () use ($change): mixed {
            Setting::query()->insertOrIgnore(['key' => self::SETTING, 'value' => '[]', 'created_at' => now(), 'updated_at' => now()]);
            Setting::query()->where('key', self::SETTING)->lockForUpdate()->first();

            $result = $change();
            $this->settings->putStoredOnly([
                self::SETTING => BlockedAddress::active()->get(['network', 'until'])->mapWithKeys(fn (BlockedAddress $row): array => [$row->network => $row->until?->getTimestamp() ?? 0])->all(),
            ]);

            return $result;
        });
    }

    private static function widest(Network $network): int
    {
        return $network->isIpv4() ? self::WIDEST_IPV4 : self::WIDEST_IPV6;
    }
}
