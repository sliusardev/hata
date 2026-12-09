<?php

use Hata\Hata;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/*
 * Every file a site receives must have a plain ASCII name: macOS's unzip cannot extract UTF-8 names from Composer's
 * release archive, and Composer's fallback needs php-zip, which some hosts lack.
 */
it('ships only plain ASCII file names', function () {
    $offending = collect(['src', 'config', 'database', 'resources', 'routes', 'stubs', 'dist'])
        ->flatMap(fn (string $folder) => File::allFiles(Hata::path($folder)))
        ->map(fn (SplFileInfo $file) => Str::after($file->getPathname(), Hata::path().'/'))
        ->reject(fn (string $path) => mb_check_encoding($path, 'ASCII'))
        ->values()
        ->all();

    expect($offending)->toBe([]);
});

/*
 * The rich text markup's layout has one source, resources/css/rich-text-content.css; the theme starter and the theme
 * guide hold the same block with the theme's scope, so a theme made from either draws figures, videos, tables and
 * sections the way the editor shows them.
 */
it('keeps the rich text block of the theme starter and the theme guide equal to Hata\'s', function () {
    $source = File::get(Hata::path('resources/css/rich-text-content.css'));
    $block = Str::between($source, '/* hata:rich-text-markup:begin', '/* hata:rich-text-markup:end */');
    $scoped = '/* hata:rich-text-markup:begin'
        .str_replace('.rich-text-content', ':is(.prose, .hata-block-body)', $block)
        .'/* hata:rich-text-markup:end */';

    expect($block)
        ->toContain('figure[data-wrap]', '.hata-embed-frame', '.hata-table', 'details', 'figcaption', 'display: flow-root')
        ->and(File::get(Hata::path('stubs/theme/assets/css/theme.css.stub')))->toContain($scoped)
        ->and(File::get(Hata::path('docs/theme-guide.md')))->toContain($scoped);
});
