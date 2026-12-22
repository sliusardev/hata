<?php

namespace Hata\Channels;

/**
 * Every address of a host name, for `PublicHttpAddress`. Resolved from the container, so tests need no DNS.
 */
class HostResolver
{
    /**
     * The IPv4 addresses as the system knows them (the hosts file too), then the IPv6 ones from DNS; empty when the name
     * has none.
     *
     * @return list<string>
     */
    public function addresses(string $host): array
    {
        $records = @dns_get_record($host, DNS_AAAA);

        return [
            ...(gethostbynamel($host) ?: []),
            ...array_values(array_filter(array_column($records === false ? [] : $records, 'ipv6'), is_string(...))),
        ];
    }
}
