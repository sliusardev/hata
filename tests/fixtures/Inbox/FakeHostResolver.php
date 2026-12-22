<?php

namespace Tests\Fixtures\Inbox;

use Hata\Channels\HostResolver;

/**
 * Names and their addresses without DNS; any other name does not resolve.
 */
class FakeHostResolver extends HostResolver
{
    /**
     * @param  array<string, list<string>>  $hosts
     */
    public function __construct(private readonly array $hosts) {}

    public function addresses(string $host): array
    {
        return $this->hosts[$host] ?? [];
    }
}
