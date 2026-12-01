<?php

namespace Themes\WithCode;

use Hata\Themes\Theme as BaseTheme;

class Theme extends BaseTheme
{
    /**
     * Counts its runs in the container, so a test sees how often the theme booted in one request.
     */
    public function boot(): void
    {
        app()->instance('themes.with-code.boots', (app()->bound('themes.with-code.boots') ? app('themes.with-code.boots') : 0) + 1);
    }

    public function greeting(string $name): string
    {
        return "Hello, {$name}, from {$this->manifest->key}";
    }

    protected function secret(): string
    {
        return 'not for views';
    }
}
