<?php

namespace Hata\Payments;

use Hata\Features\FeatureOffWidget;

/**
 * Over the payments and the gateways while the feature `payments` is off: nobody can begin to pay.
 */
final class PaymentsOffWidget extends FeatureOffWidget
{
    protected ?string $heading = 'hata::features.payments.off_heading';

    protected ?string $message = 'hata::features.payments.off_message';

    protected static function feature(): string
    {
        return 'payments';
    }
}
