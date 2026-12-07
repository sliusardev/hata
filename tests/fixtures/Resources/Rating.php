<?php

namespace Tests\Fixtures\Resources;

use Hata\Support\Content\Fields\Number;

/**
 * A site's own field kind: a number drawn with the site's view (`fixtures::rating`, in tests/fixtures/views).
 */
class Rating extends Number
{
    public function view(): string
    {
        return 'fixtures::rating';
    }
}
