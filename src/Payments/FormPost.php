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
    public function __construct(public string $url, public array $fields, ?string $externalId = null, ?CarbonInterface $expiresAt = null, array $data = [])
    {
        parent::__construct($externalId, $expiresAt, $data);
    }

    public function toArray(): array
    {
        return ['step' => 'form', 'url' => $this->url, 'fields' => $this->fields];
    }
}
