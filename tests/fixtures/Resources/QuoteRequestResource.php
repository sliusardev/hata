<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Resource;

/**
 * Not registered: its class name gives the key `quote-requests`.
 */
class QuoteRequestResource extends Resource
{
    public static string $model = Maker::class;

    public function form(): array
    {
        return [];
    }

    public function table(): array
    {
        return [];
    }
}
