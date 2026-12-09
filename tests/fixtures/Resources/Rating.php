<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\TextInput;

/**
 * A site's own field kind: a number drawn with the site's view (`fixtures::rating`, in tests/fixtures/views).
 */
class Rating extends TextInput
{
    public bool $isNumeric = true;

    public function view(): string
    {
        return 'fixtures::rating';
    }
}
