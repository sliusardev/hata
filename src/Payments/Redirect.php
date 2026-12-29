<?php

namespace Hata\Payments;

use Carbon\CarbonInterface;

/**
 * The buyer pays at an address of the provider's.
 */
final readonly class Redirect extends NextStep
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(public string $url, ?string $externalId = null, ?CarbonInterface $expiresAt = null, array $data = [])
    {
        parent::__construct($externalId, $expiresAt, $data);
    }

    public function toArray(): array
    {
        return ['step' => 'redirect', 'url' => $this->url];
    }
}
