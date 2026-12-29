---
title: "Message templates"
description: What the site writes to its team and its customers when something happens, with words edited in the admin and email layouts in files.
---

An order is placed, a booking is made, a review is left: somebody has to hear of it. You declare such a **message** once in
code. The admin then switches it on or off, picks who gets it and edits its words, under **Messages and channels →
Templates**. The full reference is [Outgoing messages](/hata/reference/outbox/).

The menu item appears once the site, or one of its packages, declares a message.

## Declare a message

A message is a class. This one tells the team of a new booking:

```php
<?php

namespace App\Hata\Outgoing;

use App\Models\Booking;
use Hata\Outbox\Audience;
use Hata\Outbox\OutgoingMessage;
use Illuminate\Database\Eloquent\Model;

class NewBooking extends OutgoingMessage
{
    public static function key(): string
    {
        return 'site.new-booking';
    }

    public static function audience(): Audience
    {
        return Audience::Team;
    }

    public function label(): string
    {
        return 'New booking';
    }

    public function group(): string
    {
        return 'Bookings';
    }

    public function placeholders(): array
    {
        return ['name' => 'Who booked', 'date' => 'The day'];
    }

    public function values(Model $record): array
    {
        return ['name' => $record->name, 'date' => $record->date->format('d.m.Y')];
    }

    public function defaults(string $locale): array
    {
        return [
            'subject' => 'Booking for {date}: {name}',
            'intro' => 'A new booking from the site.',
            'outro' => '',
            'short' => 'Booking {date}: {name}',
        ];
    }

    public function layouts(): array
    {
        return ['full' => 'mail.new-booking.full'];
    }

    public function viewData(Model $record): array
    {
        return ['booking' => $record];
    }

    public function url(Model $record): ?string
    {
        return url('/admin/bookings/'.$record->getKey());
    }

    public function sample(): Model
    {
        // an invented record for the preview and the test, never a real customer's
        return (new Booking)->forceFill(['id' => 1, 'name' => 'Olena', 'date' => now()]);
    }
}
```

Register it in a provider's `boot()`, and send it where the thing happens:

```php
use Hata\Hata;

Hata::outbox()->add(NewBooking::class);

Hata::outbox()->send(NewBooking::class, $booking);
```

The model needs one trait, so that its deliveries are removed with it:

```php
use Hata\Channels\HasDeliveries;

class Booking extends Model
{
    use HasDeliveries;
}
```

`send()` waits for the database commit and never throws, so a mail server that is down does not cost you the booking.

To see under a booking where its messages went, and to send one again, list the deliveries in the booking's resource:

```php
use Hata\Resources\RelationManagers\DeliveriesRelationManager;

public function getRelations(): array
{
    return [DeliveriesRelationManager::class];
}
```

## To the team or to the customer

| `audience()` | Goes to | Starts |
|---|---|---|
| `Audience::Team` | the channels ticked in the admin: email, Telegram, Slack, a webhook | switched on |
| `Audience::Customer` | the address from `recipient($record)`, by email | switched off |

A customer's message may also say the customer's language with `locale($record)`; the admin then has the words in each of
the site's content languages. Nothing is written to a customer until you switch the message on. A message without which something does not work
(a link to pay) may return `true` from `startsActive()`: it is then on until the admin switches it off.

A team message with no channel ticked goes nowhere, and the list says so. How to set channels up:
[Contact forms](/hata/data/public-forms/#4-pass-them-on). A channel added later works with every message: email gets the
whole letter, everything else the short text and the link.

## The words

In the admin: subject, opening, closing and the short text for messengers. `{name}` and the other placeholders are replaced
when the message is sent. A field left as it is follows the default words of your code; "Default words" puts them back.
"Preview" shows the letter as typed, and "Send a test" sends it with the sample record.

In the short text `*bold*` is bold and `` `{phone}` `` copies with a tap in Telegram, where the link is a button; other
messengers get plain text. A line with nothing to put in it, such as a comment nobody wrote, is left out.

## Email layouts

The letter's look is a Blade file, so it lives in git and an edit of the words cannot break it:

```blade
<x-hata::mail.frame :heading="$subject">
    <p>{{ $intro }}</p>

    <x-hata::mail.panel>
        <x-hata::mail.rows :rows="['Name' => $booking->name, 'Day' => $booking->date->format('d.m.Y')]" />
    </x-hata::mail.panel>

    <x-hata::mail.button :url="$url">Open the booking</x-hata::mail.button>

    <p>{{ $outro }}</p>
</x-hata::mail.frame>
```

A package brings its layouts, so its letters work at once. To change one, or to add another to choose from:

```bash
php artisan hata:mail-layout shop.order-team compact
```

This copies a ready layout to `resources/views/hata/mail/shop-order-team/compact.blade.php`. A file with the name of a
package's layout replaces it; a new name is one more choice in the admin. The files belong to the site, not to the theme,
so changing the theme does not touch your letters. A file `compact-text.blade.php` beside it is the plain-text version.

In the admin a layout is called by its file's name. Name it in your language with a line of `lang/<locale>/hata_mail.php`
(`hata_mail.<message>.<name>`), or, in a message of your own, with `layoutLabels()`: `['full' => __('mail.layouts.full')]`.

A layout that is deleted or fails never costs the message: the package's first layout goes out instead, with a warning in
the log and in the preview.

## Cron and the queue

As for [contact forms](/hata/data/public-forms/#6-cron-and-the-queue): with a queue a worker sends, and cron repeats what
failed.
