<?php

namespace Hata\Payments;

/**
 * For a provider whose keys can be tried ("Check the connection").
 */
interface ChecksSettings
{
    /**
     * Returns when the service takes the settings; moves no money.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws PaymentFailed
     */
    public function check(array $settings): void;
}
