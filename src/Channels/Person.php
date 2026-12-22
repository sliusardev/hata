<?php

namespace Hata\Channels;

/**
 * Whom a channel may send to (`SendsToPeople`): a person, or a group they share. The name is theirs to choose, so it
 * proves nothing and is escaped where it is shown.
 */
final readonly class Person
{
    /**
     * @param  string  $id  what the channel sends by
     * @param  string|null  $about  what tells two of one name apart: `@olena`, "group"
     */
    public function __construct(public string $id, public string $name, public ?string $about = null) {}
}
