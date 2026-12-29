<?php

namespace Hata\Testing;

use Hata\Forms\Components\Field;
use Hata\Forms\Components\Section;
use Hata\Payments\HoldsPayments;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentProvider;
use Hata\Payments\PaymentProviders;
use Hata\Payments\ReceivesNotices;
use Hata\Support\Settings\SecretFields;
use Illuminate\Http\Request;
use PHPUnit\Framework\Assert;

/**
 * For the test of a payment provider (Hata's, a site's or a package's): what every one of them must hold.
 */
trait PaymentProviderContract
{
    /**
     * Its type and name are good, its secrets are `password()` fields, and a notice nobody proved is refused.
     *
     * @param  class-string<PaymentProvider>  $class
     * @param  list<string>  $secrets  the names of the settings that must not be shown: all its keys and tokens
     * @param  Request|null  $forged  a notice with a wrong signature; needed for a provider that `ReceivesNotices`
     * @param  array<string, mixed>  $settings  the settings the notice is read with
     */
    protected function assertPaymentProvider(string $class, array $secrets = [], ?Request $forged = null, array $settings = []): void
    {
        // throws for a bad type, one too long, or a class of another type
        $provider = (new PaymentProviders)->add($class)->provider($class::type());

        Assert::assertInstanceOf($class, $provider);
        Assert::assertNotSame('', trim($provider->label()), 'The provider has no name.');
        Assert::assertStringNotContainsString('::', $provider->label(), 'The name of the provider is not translated.');

        $schema = $provider->schema();

        foreach ($schema as $field) {
            Assert::assertTrue($field instanceof Field || $field instanceof Section, 'The schema holds something that is no field.');
        }

        $hidden = array_map(fn (Field $field): string => $field->name, SecretFields::in($schema));

        Assert::assertEqualsCanonicalizing($secrets, $hidden, 'The secrets of the settings are exactly the password() fields.');

        if ($provider instanceof HoldsPayments) {
            Assert::assertGreaterThan(0, $provider->holdDays(), 'A hold lasts at least a day.');
        }

        if ($provider instanceof ReceivesNotices) {
            Assert::assertNotNull($forged, 'Give the contract a notice with a wrong signature.');
            $refused = false;

            try {
                $provider->notice($forged, $settings);
            } catch (PaymentFailed) {
                $refused = true;
            }

            Assert::assertTrue($refused, 'A notice with a wrong signature must be refused with a PaymentFailed.');
        }
    }
}
