<?php

namespace Hata\Payments;

use Carbon\CarbonInterface;

/**
 * A view of the provider's own on the payment's page: a script widget, a QR code, written instructions.
 */
final readonly class ProviderView extends NextStep
{
    /**
     * @param  array<string, mixed>  $viewData  given to the view; stored as JSON, so no objects
     * @param  array<string, mixed>  $data
     */
    public function __construct(public string $view, public array $viewData = [], ?string $externalId = null, ?CarbonInterface $expiresAt = null, array $data = [])
    {
        parent::__construct($externalId, $expiresAt, $data);
    }

    public function toArray(): array
    {
        return ['step' => 'view', 'view' => $this->view, 'data' => $this->viewData];
    }
}
