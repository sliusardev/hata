<?php

namespace Hata\Console\Commands;

use Hata\Hata;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;

#[Signature('hata:payment-provider
    {name : The name of the payment service, such as FastPay}')]
#[Description('Create a payment provider, a service the site takes money through: its class in app/Hata/Payments and its config entry')]
class MakePaymentProvider extends MakeListedClass
{
    protected function thing(): string
    {
        return 'payment provider';
    }

    protected function suffix(): string
    {
        return 'Provider';
    }

    protected function folder(): string
    {
        return 'Payments';
    }

    protected function stub(): string
    {
        return 'payment-provider.stub';
    }

    protected function listedIn(): array
    {
        return ['payments', 'providers'];
    }

    protected function taken(): array
    {
        return Hata::payments()->types();
    }

    protected function next(): array
    {
        return [
            'Write its keys in schema(), the opening of a payment in start() and the question about it in status().',
            'What else the service can (notices, holds, refunds) are interfaces of Hata\Payments to implement.',
            'It is in "Add gateway" at /'.config('hata.panel.path').'/payment-gateways.',
        ];
    }
}
