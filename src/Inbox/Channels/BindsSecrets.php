<?php

namespace Hata\Inbox\Channels;

/**
 * For a channel whose secrets were given for one address: when that changes, the stored ones are not kept, so nobody who
 * may edit the channel can have them sent elsewhere. One still in use must be typed again, the others are deleted
 * (`InboxChannel::mergeSettings()`). The secrets are the `password()` fields of `schema()`.
 */
interface BindsSecrets
{
    /**
     * What the secrets are for: another value means they must be given anew.
     *
     * @param  array<string, mixed>  $settings
     */
    public function secretsAreFor(array $settings): string;

    /**
     * The names of the secrets a message is sent with under these settings.
     *
     * @param  array<string, mixed>  $settings
     * @return list<string>
     */
    public function secretsInUse(array $settings): array;
}
