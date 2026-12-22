<?php

namespace Hata\Channels;

use Hata\Forms\Components\Field;
use Hata\Forms\Components\Section;

/**
 * A way messages leave the site (email, a webhook, a messenger), whatever they are about: a public form's now, a module's own
 * later. `Hata::channels()->add(DiscordChannel::class)` in a
 * provider's `boot()`. Made by the container when it is needed; `$settings` are what `schema()`'s fields stored.
 */
interface Channel
{
    /**
     * The name it is stored under (`telegram`): lowercase letters and digits joined by hyphens or dots, at most 64.
     */
    public static function type(): string;

    /**
     * Its name in the admin, translated.
     */
    public function label(): string;

    /**
     * The fields of its settings. A secret is a `TextInput::password()`.
     *
     * @return list<Field|Section>
     */
    public function schema(): array;

    /**
     * Where the message goes, as the admin shows it: no token and no password in it.
     *
     * @param  array<string, mixed>  $settings
     */
    public function target(array $settings): string;

    /**
     * Sends the message, within a minute. What it throws is a failed attempt: a `DeliveryFailed` is shown in the admin
     * with its reason, of anything else only the class is logged.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws DeliveryFailed
     */
    public function send(ChannelMessage $message, array $settings): Receipt;
}
