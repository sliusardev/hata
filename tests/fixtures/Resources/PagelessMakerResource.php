<?php

namespace Tests\Fixtures\Resources;

/**
 * Makers with a list alone, their records made and changed in its actions.
 */
class PagelessMakerResource extends MakerResource
{
    public function key(): string
    {
        return 'brands';
    }

    public function getPages(): array
    {
        return ['create' => false, 'edit' => false];
    }
}
