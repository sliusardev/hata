<?php

use Hata\Models\Media;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Content\BodySanitizer;
use Illuminate\Support\Facades\DB;

const EMBED_IFRAME = 'loading="lazy" allowfullscreen="" referrerpolicy="strict-origin-when-cross-origin" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" '
    .'style="position:absolute;inset:0;width:100%;height:100%;border:0"></iframe>';

const EMBED_FRAME = '<div class="hata-embed-frame" style="position:relative;aspect-ratio:var(--hata-embed-ratio,16/9)">';

it('renders youtube embeds from youtube-nocookie', function () {
    $html = '<p>a</p><figure data-embed="youtube" data-id="dQw4w9WgXcQ"><figcaption>Our film</figcaption></figure>';

    expect((string) (new BodyRenderer)->render($html))->toBe(
        '<p>a</p><figure class="hata-embed" data-embed="youtube">'.EMBED_FRAME
        .'<iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ" title="Our film" '.EMBED_IFRAME
        .'</div><figcaption>Our film</figcaption></figure>'
    );
});

it('renders unlisted vimeo with its hash, titled "Video" without a caption', function () {
    $html = '<figure data-embed="vimeo" data-id="76979871" data-hash="abc123def4"></figure>';

    expect((string) (new BodyRenderer)->render($html))->toBe(
        '<figure class="hata-embed" data-embed="vimeo">'.EMBED_FRAME
        .'<iframe src="https://player.vimeo.com/video/76979871?dnt=1&amp;h=abc123def4" title="Video" '.EMBED_IFRAME
        .'</div></figure>'
    );
});

it('titles the player in the page language', function () {
    app()->setLocale('uk');

    expect((string) (new BodyRenderer)->render('<figure data-embed="youtube" data-id="dQw4w9WgXcQ"></figure>'))
        ->toContain('title="Відео"');
});

it('renders old bodies unchanged', function () {
    // A bare image, as bodies were stored before figures: the same markup the renderer gave then.
    $media = Media::factory()->image(640, 480)->create();
    $html = '<p>a</p><img data-media-id="'.$media->id.'" alt="Old">';

    expect((string) (new BodyRenderer)->render($html))->toBe(
        '<p>a</p><img alt="Old" src="'.e($media->url()).'" width="640" height="480" loading="lazy" decoding="async">'
    );
});

it('keeps figure alignment, width, wrap and caption', function () {
    $media = Media::factory()->image(640, 480)->create();
    $html = '<figure data-align="start" data-width="50" data-wrap="true"><img data-media-id="'.$media->id.'" alt="A"><figcaption>Caption</figcaption></figure>';

    expect((string) (new BodyRenderer)->render($html))->toBe(
        '<figure data-align="start" data-width="50" data-wrap="true"><img alt="A" src="'.e($media->url()).'" width="640" height="480" loading="lazy" decoding="async"><figcaption>Caption</figcaption></figure>'
    );
});

it('drops a missing image with its figure and caption', function () {
    expect((string) (new BodyRenderer)->render('<p>a</p><figure data-align="end"><img data-media-id="999999" alt=""><figcaption>Gone</figcaption></figure>'))
        ->toBe('<p>a</p>');
});

it('costs one query for all images and none for embeds', function () {
    $first = Media::factory()->image()->create();
    $second = Media::factory()->image()->create();
    $html = '<figure><img data-media-id="'.$first->id.'" alt=""></figure><figure data-embed="youtube" data-id="dQw4w9WgXcQ"></figure>'
        .'<p><img data-media-id="'.$second->id.'" alt=""></p><figure data-embed="vimeo" data-id="76979871"></figure>';

    DB::enableQueryLog();
    (new BodyRenderer)->render($html);
    $withImages = count(DB::getQueryLog());
    DB::flushQueryLog();
    (new BodyRenderer)->render('<figure data-embed="youtube" data-id="dQw4w9WgXcQ"></figure><figure data-embed="vimeo" data-id="76979871"></figure>');
    $embedsOnly = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($withImages)->toBe(1)->and($embedsOnly)->toBe(0);
});

it('finds media ids inside figures', function () {
    $html = '<figure data-align="start"><img data-media-id="7" alt=""><figcaption>C</figcaption></figure><img data-media-id="3"><figure><img data-media-id="7"></figure>';

    expect((new BodySanitizer)->mediaIds($html))->toBe([7, 3]);
});

it('removes an image\'s figure when the media is deleted', function () {
    $html = '<p>a</p><figure data-align="end" data-width="25"><img data-media-id="7" alt=""><figcaption>Caption</figcaption></figure><figure><img data-media-id="8" alt=""></figure>';

    expect((new BodySanitizer)->withoutMedia($html, 7))->toBe('<p>a</p><figure><img data-media-id="8" alt=""></figure>')
        ->and((new BodySanitizer)->withoutMedia('<figure><img data-media-id="7"><figcaption>C</figcaption></figure>', 7))->toBeNull();
});
