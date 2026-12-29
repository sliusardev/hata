<?php

namespace Hata\Outbox;

use Illuminate\Database\Eloquent\Model;

/**
 * Something the site writes when a thing happens (docs/specs/outbox.md): `Hata::outbox()->add(OrderForTeam::class)` in a
 * provider's `boot()`, `Hata::outbox()->send(OrderForTeam::class, $order)` where it happens. Made by the container; asked
 * again at every attempt, so a repeated one tells of the record as it is then. Its record uses `HasDeliveries`, so that
 * the deliveries, a customer's address among them, go with it.
 */
abstract class OutgoingMessage
{
    /**
     * `shop.order-team`: what is stored, and with hyphens for dots the folder of the site's layouts.
     */
    abstract public static function key(): string;

    abstract public static function audience(): Audience;

    /**
     * Its switch until the admin turns it: a team's message is on, a customer's off unless it says otherwise (one
     * without which something does not work, such as the link to pay).
     */
    public function startsActive(): bool
    {
        return static::audience() === Audience::Team;
    }

    /**
     * Its name in the admin, translated.
     */
    abstract public function label(): string;

    public function description(): ?string
    {
        return null;
    }

    /**
     * What the list puts it under, translated.
     */
    abstract public function group(): string;

    /**
     * What the words may hold as `{name}`.
     *
     * @return array<string, string> name => description
     */
    abstract public function placeholders(): array;

    /**
     * Their values, plain text.
     *
     * @return array<string, string>
     */
    abstract public function values(Model $record): array;

    /**
     * The words until the admin writes others.
     *
     * @return array{subject: string, intro: string, outro: string, short: string}
     */
    abstract public function defaults(string $locale): array;

    /**
     * The package's email layouts; the first is what goes out when another fails. A view `<name>-text` beside one is its
     * plain text.
     *
     * @return non-empty-array<string, string> name => view
     */
    abstract public function layouts(): array;

    /**
     * What the package's layouts are called in the admin, by name; one left out is called by its name. The site's line
     * `hata_mail.<message>.<name>` goes first.
     *
     * @return array<string, string>
     */
    public function layoutLabels(): array
    {
        return [];
    }

    /**
     * What a layout receives beside `$subject`, `$intro`, `$outro` and `$url`.
     *
     * @return array<string, mixed>
     */
    public function viewData(Model $record): array
    {
        return [];
    }

    /**
     * Words put before the subject and the short text for this record ("Corrected:"), which the admin's words cannot
     * lose. Asked in the letter's language; null: none.
     */
    public function notice(Model $record): ?string
    {
        return null;
    }

    /**
     * The customer's address; null: nothing is sent.
     */
    public function recipient(Model $record): ?string
    {
        return null;
    }

    /**
     * The customer's language; null: the default content language.
     */
    public function locale(Model $record): ?string
    {
        return null;
    }

    public function replyTo(Model $record): ?string
    {
        return null;
    }

    /**
     * The record in the admin, built on `APP_URL`.
     */
    public function url(Model $record): ?string
    {
        return null;
    }

    /**
     * The same for programs: what a webhook sends beside `event`.
     *
     * @return array<string, mixed>
     */
    public function payload(Model $record): array
    {
        return [];
    }

    public function event(): string
    {
        return static::key();
    }

    /**
     * An invented record for the preview and the test, never a real customer's.
     */
    abstract public function sample(): Model;
}
