<?php

use Hata\Support\Seo\PageMeta;

it('normalises a description', function (?string $in, ?string $out) {
    expect(PageMeta::normalizeDescription($in))->toBe($out);
})->with([
    'tags and entities' => ['<p>Fish &amp; <b>chips</b></p>', 'Fish & chips'],
    'whitespace' => ["  a\n\n  b\t c ", 'a b c'],
    'blank' => ['  <p> </p> ', null],
    'null' => [null, null],
]);

it('cuts a long description on a word boundary with an ellipsis', function () {
    $text = str_repeat('слово ', 40);
    $cut = PageMeta::normalizeDescription($text);

    expect(mb_strlen($cut))->toBeLessThanOrEqual(160)
        ->and($cut)->toEndWith('…')
        ->and(mb_substr($cut, 0, -1))->not->toEndWith(' ')
        ->and(str_starts_with($text, mb_substr($cut, 0, -1)))->toBeTrue();
});

it('keeps a description of exactly 160 characters whole', function () {
    expect(PageMeta::normalizeDescription(str_repeat('a', 160)))->toBe(str_repeat('a', 160));
});

it('leaves the empty values out of a block, and keeps zero and false', function () {
    $meta = (new PageMeta)
        ->schema('product', ['@type' => 'Product', 'name' => '', 'sku' => null, 'images' => [], 'brand' => ['@type' => 'Brand', 'name' => null], 'offers' => ['@type' => 'Offer', 'price' => 0, 'sold' => false]])
        ->schema('typeless', ['name' => 'No type'])
        ->schema('empty', ['@type' => 'Thing', 'name' => '']);

    expect($meta->schemas())->toBe(['product' => ['@type' => 'Product', 'offers' => ['@type' => 'Offer', 'price' => 0, 'sold' => false]]]);
});

it('puts the blocks back as they were', function () {
    $meta = (new PageMeta)->schema('article', ['@type' => 'Article', 'headline' => 'Kept']);
    $before = clone $meta;

    $meta->schema('article', null)->schema('mine', ['@type' => 'Thing', 'name' => 'Mine'])->restore($before);

    expect(array_keys($meta->schemas()))->toBe(['article']);
});
