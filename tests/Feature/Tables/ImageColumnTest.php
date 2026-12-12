<?php

use Hata\Support\Admin\Lists\ListContext;
use Hata\Tables\Columns\ImageColumn;
use Hata\Tables\Record;
use Tests\Fixtures\Pages\GridPage;

/**
 * The drawn markup of an image column for one array record.
 *
 * @param  array<string, mixed>  $attributes
 */
function imageCell(ImageColumn $column, array $attributes): string
{
    $compiled = $column->toTableColumn(new GridPage, 10);
    $record = Record::fromArrays(['one' => $attributes])->first();

    return (string) ($compiled->value)($record, new ListContext('pages.grid', null));
}

it('draws a URL or a site path as a lazy image', function (string $url) {
    $html = imageCell(ImageColumn::make('screenshot'), ['screenshot' => $url]);

    expect($html)->toContain('src="'.e($url).'"')
        ->toContain('loading="lazy"')
        ->toContain('decoding="async"')
        ->toContain('size-10');
})->with(['https://example.test/a.png', 'http://example.test/b.jpg', '/themes/aurora/screenshot.png']);

it('draws the placeholder for no image, or for a state that is not an image address', function (mixed $state) {
    $html = imageCell(ImageColumn::make('screenshot')->placeholder('swatch', 'No screenshot'), ['screenshot' => $state]);

    expect($html)->not->toContain('<img')
        ->toContain('No screenshot')
        ->toContain('data-test="image-placeholder"');
})->with([null, '', 'javascript:alert(1)', 'screenshot.png', '//evil.test/a.png', '/\\evil.test/a.png']);

it('takes a placeholder per record from closures', function () {
    $column = ImageColumn::make('screenshot')->placeholder(
        fn (Record $record): string => $record->getAttribute('own') === true ? 'hata' : 'swatch',
        fn (Record $record): ?string => $record->getAttribute('own') === true ? null : 'No screenshot',
    );

    expect(imageCell($column, ['screenshot' => null, 'own' => false]))->toContain('No screenshot')
        ->and(imageCell($column, ['screenshot' => null, 'own' => true]))->toContain('data-test="image-placeholder"')->toContain('viewBox="0 0 40 40"')->not->toContain('No screenshot');
});

it('fills a square or round box with the image, and keeps a box of a free shape whole', function () {
    expect(imageCell(ImageColumn::make('avatar')->imageHeight(64)->square(), ['avatar' => '/a.png']))->toContain('object-cover')
        ->and(imageCell(ImageColumn::make('avatar')->imageWidth(64)->circular(), ['avatar' => '/a.png']))->toContain('object-cover')
        ->and(imageCell(ImageColumn::make('avatar')->imageWidth(64), ['avatar' => '/a.png']))->not->toContain('object-cover');
});

it('draws the default image when there is none', function () {
    $html = imageCell(ImageColumn::make('screenshot')->defaultImageUrl('/images/none.png'), ['screenshot' => null]);

    expect($html)->toContain('src="/images/none.png"');
});

it('sizes and shapes the image', function () {
    $circle = imageCell(ImageColumn::make('avatar')->imageHeight(64)->circular(), ['avatar' => '/a.png']);
    $square = imageCell(ImageColumn::make('avatar')->imageHeight('3rem')->square(), ['avatar' => '/a.png']);
    $cover = imageCell(ImageColumn::make('shot')->imageWidth('100%')->imageHeight('auto')->extraImgAttributes(['class' => 'aspect-[3/2] object-cover', 'alt' => 'Shot']), ['shot' => '/a.png']);

    expect($circle)->toContain('rounded-full')->toContain('height: 64px')->toContain('width: 64px')
        ->and($square)->toContain('height: 3rem')->toContain('width: 3rem')->not->toContain('rounded-full')
        ->and($cover)->toContain('width: 100%')->toContain('height: auto')->toContain('aspect-[3/2] object-cover')
        ->toContain('alt="Shot"')->not->toContain('size-10')->not->toContain('rounded-md');
});

it('marks an image 100% wide as a card\'s cover', function () {
    expect(ImageColumn::make('shot')->imageWidth('100%')->toTableColumn(new GridPage, 10)->cover)->toBeTrue()
        ->and(ImageColumn::make('shot')->toTableColumn(new GridPage, 10)->cover)->toBeFalse();
});

it('refuses a size that is not a length', function () {
    expect(fn () => ImageColumn::make('shot')->imageWidth('10px; color: red'))
        ->toThrow(InvalidArgumentException::class, 'imageWidth()');
});
