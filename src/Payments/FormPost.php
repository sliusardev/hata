<?php

namespace Hata\Payments;

use Carbon\CarbonInterface;

/**
 * The buyer's browser posts a form to the provider.
 */
final readonly class FormPost extends NextStep
{
    /**
     * @param  array<string, string|list<string>>  $fields  a list becomes `name[]` inputs
     * @param  array<string, mixed>  $data
     */
    public function __construct(public string $url, public array $fields, ?string $externalId = null, ?CarbonInterface $expiresAt = null, array $data = [], ?CarbonInterface $reuseUntil = null)
    {
        parent::__construct($externalId, $expiresAt, $data, $reuseUntil);
    }

    public function toArray(): array
    {
        return ['step' => 'form', 'url' => $this->url, 'fields' => $this->fields, ...($this->reuseUntil === null ? [] : ['reuse_until' => $this->reuseUntil->getTimestamp()])];
    }
}
