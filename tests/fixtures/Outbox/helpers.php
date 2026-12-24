<?php

use Acme\Reviews\Models\Review;
use Acme\Reviews\ReviewsServiceProvider;
use Hata\Channels\ChannelMessage;
use Hata\Channels\Deliverer;
use Hata\Models\ChannelConnection;
use Hata\Models\OutgoingSetting;
use Hata\Outbox\Composer;
use Illuminate\Support\Facades\File;

/**
 * The test package with its two messages, and a folder of the site's own layouts for this test alone.
 */
function bootOutbox(): void
{
    app()->register(ReviewsServiceProvider::class);

    $path = storage_path('mail-'.bin2hex(random_bytes(4)));
    config(['hata.outbox.layouts_path' => $path]);
    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($path));
}

function siteLayout(string $message, string $file, string $blade): void
{
    $folder = config('hata.outbox.layouts_path').'/'.str_replace('.', '-', $message);
    File::ensureDirectoryExists($folder);
    File::put("{$folder}/{$file}.blade.php", $blade);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function review(array $attributes = []): Review
{
    return Review::query()->create([...['author' => 'Olena', 'rating' => 5, 'email' => 'olena@example.com'], ...$attributes]);
}

/**
 * @param  array<string, mixed>  $attributes
 * @param  list<ChannelConnection>  $channels
 */
function outgoingSetting(string $key = 'reviews.new-team', array $attributes = [], array $channels = []): OutgoingSetting
{
    $setting = OutgoingSetting::for($key);
    $setting->fill($attributes)->save();
    $setting->channels()->sync(array_map(fn (ChannelConnection $channel): int => $channel->id, $channels));

    return $setting;
}

function deliverDue(): int
{
    return app(Deliverer::class)->due();
}

function composed(string $key, ?Review $review = null): ChannelMessage
{
    return app(Composer::class)->compose(Hata\Hata::outbox()->message($key), OutgoingSetting::for($key), $review ?? review());
}
