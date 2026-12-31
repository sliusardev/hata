<?php

use Illuminate\View\Compilers\BladeCompiler;

// Blaze swaps the compiler's cache folder while it folds a component; Laravel 13.50.0 kept answering with that folder
it('gives a compiled path in the cache folder the compiler has now', function () {
    $compiler = app(BladeCompiler::class);
    $cache = new ReflectionProperty($compiler, 'cachePath');
    $before = $cache->getValue($compiler);
    $view = resource_path('views/any.blade.php');

    $cache->setValue($compiler, $before.'/folding');
    $folding = $compiler->getCompiledPath($view);
    $cache->setValue($compiler, $before);

    expect(dirname($folding))->toBe($before.'/folding')
        ->and(dirname($compiler->getCompiledPath($view)))->toBe($before);
});
