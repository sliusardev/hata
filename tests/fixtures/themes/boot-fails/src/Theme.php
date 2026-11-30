<?php

namespace Themes\BootFails;

use Hata\Themes\Theme as BaseTheme;
use RuntimeException;

class Theme extends BaseTheme
{
    public function boot(): void
    {
        throw new RuntimeException('The theme fails to boot on purpose.');
    }
}
