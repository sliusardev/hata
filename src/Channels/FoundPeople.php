<?php

namespace Hata\Channels;

/**
 * What a `SendsToPeople` channel found: who wrote to it, and where the others go to do so.
 */
final readonly class FoundPeople
{
    /**
     * @param  list<Person>  $people
     * @param  string|null  $url  the address to give to people: `https://t.me/my_bot`
     */
    public function __construct(public array $people, public ?string $url = null) {}
}
