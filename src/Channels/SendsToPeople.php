<?php

namespace Hata\Channels;

/**
 * For a channel that can write only to who wrote to it first (a messenger's bot). The admin gives it a dialog "Who gets
 * messages": the people found, each with a checkbox. Each one chosen gets a delivery of their own, so a failure is
 * repeated for them alone; `send()` finds whom it is for in `$settings['person']`, an id.
 */
interface SendsToPeople
{
    /**
     * Who wrote to it lately. Nobody gets anything until chosen.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws DeliveryFailed
     */
    public function findPeople(array $settings): FoundPeople;
}
