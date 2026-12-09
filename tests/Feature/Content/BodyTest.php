<?php

use Hata\Models\Media;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Content\EntryInput;
use Illuminate\Support\Facades\DB;

dataset('hostile bodies', [
    'script element' => ['<p>a</p><script>alert(1)</script>', '<p>a</p>'],
    'onclick attribute' => ['<p onclick="x()">a</p>', '<p>a</p>'],
    'onerror attribute on an image' => ['<img data-media-id="5" alt="x" onerror="x()">', '<img data-media-id="5" alt="x">'],
    'onmouseover on a link' => ['<a href="/x" onmouseover="x()">a</a>', '<a href="/x">a</a>'],
    'javascript link' => ['<a href="javascript:alert(1)">x</a>', '<a>x</a>'],
    'javascript link in mixed case' => ['<a href="JaVaScRiPt:alert(1)">x</a>', '<a>x</a>'],
    'javascript link after whitespace' => ['<a href="  javascript:alert(1)">x</a>', '<a>x</a>'],
    'javascript link with an encoded letter' => ['<a href="&#106;avascript:alert(1)">x</a>', '<a>x</a>'],
    'javascript link with an encoded tab' => ['<a href="jav&#x09;ascript:alert(1)">x</a>', '<a>x</a>'],
    'javascript link with an encoded colon' => ['<a href="javascript&colon;alert(1)">x</a>', '<a>x</a>'],
    'data link' => ['<a href="data:text/html,x">x</a>', '<a>x</a>'],
    'vbscript link' => ['<a href="vbscript:msgbox(1)">x</a>', '<a>x</a>'],
    'xmp' => ['<p>a</p><xmp><b>x</b></xmp>', '<p>a</p>'],
    'noembed' => ['<p>a</p><noembed>x</noembed>', '<p>a</p>'],
    'noframes' => ['<p>a</p><noframes>x</noframes>', '<p>a</p>'],
    'plaintext' => ['<p>a</p><plaintext><b>x', '<p>a</p>'],
    'target other than blank' => ['<a href="/x" target="_top">a</a>', '<a href="/x">a</a>'],
    'rel without a target' => ['<a href="/x" rel="author">a</a>', '<a href="/x">a</a>'],
    'blank target gets its own rel' => ['<a href="/x" target="_blank" rel="opener">a</a>', '<a href="/x" target="_blank" rel="noopener noreferrer">a</a>'],
    'blank target without a rel' => ['<a href="/x" target="_blank">a</a>', '<a href="/x" target="_blank" rel="noopener noreferrer">a</a>'],
    'iframe' => ['<p>a</p><iframe src="https://example.com"></iframe>', '<p>a</p>'],
    'style attribute' => ['<p style="color:red">a</p>', '<p>a</p>'],
    'style element' => ['<style>p{color:red}</style><p>a</p>', '<p>a</p>'],
    'image with a non-numeric id' => ['<p>a</p><img data-media-id="abc" alt="x">', '<p>a</p>'],
    'image with a partly numeric id' => ['<p>a</p><img data-media-id="5abc">', '<p>a</p>'],
    'image with a src and no id' => ['<p>a</p><img src="https://example.com/a.png" alt="x">', '<p>a</p>'],
    'image with a src and an id' => ['<img src="https://example.com/a.png" data-media-id="7" alt="x">', '<img data-media-id="7" alt="x">'],
    'svg' => ['<p>a</p><svg><script>alert(1)</script><circle r="1"></circle></svg>', '<p>a</p>'],
    'math' => ['<p>a</p><math><mi>x</mi></math>', '<p>a</p>'],
    'form with an input' => ['<p>a</p><form action="/x"><input name="a"></form>', '<p>a</p>'],
    'input' => ['<p>a</p><input name="a" value="b">', '<p>a</p>'],
    'unknown attribute on a paragraph' => ['<p class="x" data-foo="1">a</p>', '<p>a</p>'],
    'unknown attribute on a link' => ['<a href="/x" class="y">a</a>', '<a href="/x">a</a>'],
]);

it('removes hostile markup', function (string $input, string $expected) {
    expect((new BodySanitizer)->clean($input))->toBe($expected);
})->with('hostile bodies');

it('keeps the allowed markup', function () {
    $html = '<h2>T</h2><p><strong>b</strong> <em>i</em> <u>u</u> <s>s</s> <code>c</code><br>x</p>'
        .'<ul><li>a</li></ul><ol><li>b</li></ol><blockquote>q</blockquote><hr><pre>p</pre>'
        .'<p><a href="https://example.com/a?b=1&amp;c=2" target="_blank" rel="noopener noreferrer">l</a> '
        .'<a href="mailto:a@example.com">m</a> <a href="tel:+380501234567">t</a> <a href="/about">r</a></p>'
        .'<img data-media-id="12" alt="Alt">';

    expect((new BodySanitizer)->clean($html))->toBe($html);
});

it('turns an empty result into null', function (?string $input) {
    expect((new BodySanitizer)->clean($input))->toBeNull();
})->with([null, '', '   ', '<script>x</script>', '<p></p>', '<p> </p><p><br></p>', '<h2></h2>', "<p>\u{a0}</p>"]);

it('keeps Cyrillic text unchanged through clean and render', function () {
    $html = '<p>Привіт, світе! Їжак, ґанок, «лапки» — тире.</p><h2>Заголовок</h2>';

    expect((new BodySanitizer)->clean($html))->toBe($html)
        ->and((string) (new BodyRenderer)->render($html))->toBe($html);
});

it('lists the media ids of the images in order, once each', function () {
    $html = '<p>a</p><img data-media-id="3"><p><img data-media-id="1"></p><img data-media-id="3">';

    expect((new BodySanitizer)->mediaIds($html))->toBe([3, 1])
        ->and((new BodySanitizer)->mediaIds('<p>none</p>'))->toBe([])
        ->and((new BodySanitizer)->mediaIds(null))->toBe([]);
});

it('removes the images of one file and keeps the others', function () {
    $html = '<p>a</p><img data-media-id="3" alt="x"><p><img data-media-id="1" alt="y"></p><img data-media-id="3">';

    expect((new BodySanitizer)->withoutMedia($html, 3))->toBe('<p>a</p><p><img data-media-id="1" alt="y"></p>')
        ->and((new BodySanitizer)->withoutMedia('<img data-media-id="3">', 3))->toBeNull()
        ->and((new BodySanitizer)->withoutMedia(null, 3))->toBeNull();
});

it('renders the images from one query', function () {
    $media = Media::factory()->image(640, 480)->create();
    $html = '<p>a</p><img data-media-id="'.$media->id.'" alt="Mine"><p><img data-media-id="'.$media->id.'" alt="Mine"></p>'
        .'<img data-media-id="999999" alt="Gone">';

    DB::enableQueryLog();
    $out = (string) (new BodyRenderer)->render($html);
    $queries = DB::getQueryLog();

    expect($queries)->toHaveCount(1)
        ->and(substr_count($out, '<img'))->toBe(2)
        ->and(substr_count($out, 'src="'.e($media->url()).'"'))->toBe(2)
        ->and($out)->toContain('width="640"', 'height="480"', 'loading="lazy"', 'decoding="async"', 'alt="Mine"')
        ->and($out)->not->toContain('999999');
});

it('falls back to the file alt when the image has none', function () {
    $media = Media::factory()->image()->create(['alt' => ['en' => 'From the file']]);

    $out = (string) (new BodyRenderer)->render('<img data-media-id="'.$media->id.'" alt="">');

    expect($out)->toContain('alt="From the file"');
});

it('drops an image whose file is not an image', function () {
    $document = Media::factory()->document()->create();

    expect((string) (new BodyRenderer)->render('<p>a</p><img data-media-id="'.$document->id.'">'))->toBe('<p>a</p>');
});

it('makes no query for a body without images', function () {
    DB::enableQueryLog();
    $out = (string) (new BodyRenderer)->render('<p>Text</p>');

    expect(DB::getQueryLog())->toBeEmpty()
        ->and($out)->toBe('<p>Text</p>')
        ->and((string) (new BodyRenderer)->render(null))->toBe('');
});

it('wraps tables for scrolling', function () {
    $html = '<p>a</p><table><tbody><tr><th>h</th></tr><tr><td><table><tbody><tr><td>inner</td></tr></tbody></table></td></tr></tbody></table>';

    expect((string) (new BodyRenderer)->render($html))->toBe(
        '<p>a</p><div class="hata-table"><table><tbody><tr><th>h</th></tr><tr><td><table><tbody><tr><td>inner</td></tr></tbody></table></td></tr></tbody></table></div>'
    );
});

it('renders a body without tables, images or embeds without parsing', function () {
    // A parse would write the entity out as an apostrophe, so the body coming back byte for byte shows it was not parsed.
    $html = str_repeat('<p>It&#39;s a paragraph about a table, an image and a video, with <strong>bold</strong> text.</p>', 600);

    expect(strlen($html))->toBeGreaterThan(50_000)
        ->and((string) (new BodyRenderer)->render($html))->toBe($html);
});

it('does not cut a long body', function () {
    $html = str_repeat('<p>Абзац тексту.</p>', 5000);

    expect((new BodySanitizer)->clean($html))->toBe($html);
});

it('keeps the tail of a body under the form\'s limit that grows past the cut once its entities are written out', function () {
    // Each `&` comes back from the parser as `&amp;`: five times the bytes, past BodySanitizer::MAX_LENGTH.
    $html = '<p>'.str_repeat('&', EntryInput::BODY_MAX_BYTES - 20).'tail</p>';

    expect(strlen($html))->toBeLessThan(EntryInput::BODY_MAX_BYTES)
        ->and((new BodySanitizer)->clean($html))->toEndWith('&amp;tail</p>');
});

it('keeps a body that has only an image or a rule', function (string $html) {
    expect((new BodySanitizer)->clean($html))->toBe($html);
})->with(['<p></p><hr>', '<img data-media-id="4" alt="">']);

it('is stable for a pre that starts with a newline', function () {
    $sanitizer = new BodySanitizer;
    $once = $sanitizer->clean("<pre>\n\nx</pre>");

    expect($once)->toBe("<pre>\n\nx</pre>")
        ->and($sanitizer->clean($once))->toBe($once)
        ->and($sanitizer->clean('<pre>x</pre>'))->toBe('<pre>x</pre>');
});

it('leaves no newline mark in the text of a pre the field cannot keep', function () {
    $clean = (string) (new BodySanitizer)->clean("<pre>\n\nx</pre>", ['bold']);

    expect($clean)->not->toContain("\u{E000}")
        ->and(trim($clean))->toBe('x');
});

it('cuts the input to the limit before parsing', function () {
    $cleaned = (new BodySanitizer)->clean('<p>'.str_repeat('я', BodySanitizer::MAX_LENGTH).'</p>');

    expect(strlen($cleaned))->toBeLessThanOrEqual(BodySanitizer::MAX_LENGTH + 20)
        ->and(mb_check_encoding($cleaned, 'UTF-8'))->toBeTrue();
});

it('keeps text alignment on paragraphs and headings', function () {
    $sanitizer = new BodySanitizer;

    expect($sanitizer->clean('<p style="text-align: center">a</p>'))->toBe('<p style="text-align: center">a</p>')
        ->and($sanitizer->clean('<h2 style="TEXT-ALIGN:justify;">a</h2>'))->toBe('<h2 style="text-align: justify">a</h2>')
        ->and($sanitizer->clean('<h3 style=" text-align : end ">a</h3><h4 style="text-align:start">b</h4>'))
        ->toBe('<h3 style="text-align: end">a</h3><h4 style="text-align: start">b</h4>');
});

it('drops any other style', function (string $input, string $expected) {
    expect((new BodySanitizer)->clean($input))->toBe($expected);
})->with([
    'a colour' => ['<p style="color:red">a</p>', '<p>a</p>'],
    'alignment with a colour' => ['<p style="text-align:center;color:red">a</p>', '<p>a</p>'],
    'left, which is not a choice' => ['<p style="text-align: left">a</p>', '<p>a</p>'],
    'alignment on a list item' => ['<ul><li style="text-align: center">a</li></ul>', '<ul><li>a</li></ul>'],
    'alignment on a cell' => ['<table><tbody><tr><td style="text-align: center">a</td></tr></tbody></table>', '<table><tbody><tr><td>a</td></tr></tbody></table>'],
]);

it('keeps tables with spans', function () {
    $sanitizer = new BodySanitizer;
    $html = '<table><tbody><tr><th colspan="2">h</th></tr><tr><td rowspan="1">a</td><td><p>b</p></td></tr></tbody></table>';

    expect($sanitizer->clean($html))->toBe($html)
        ->and($sanitizer->clean('<table><tbody><tr><td colspan="0" rowspan="101">a</td><td colspan="x" colwidth="120" style="width: 10px">b</td><td colspan="100">c</td></tr></tbody></table>'))
        ->toBe('<table><tbody><tr><td>a</td><td>b</td><td colspan="100">c</td></tr></tbody></table>')
        ->and($sanitizer->clean('<table style="min-width: 50px"><colgroup><col style="min-width: 25px"></colgroup><thead><tr><th>h</th></tr></thead></table>'))
        ->toBe('<table><tbody><tr><th>h</th></tr></tbody></table>');
});

it('keeps details', function () {
    $sanitizer = new BodySanitizer;
    $html = '<details><summary>S</summary><div data-type="details-content"><p>x</p></div></details>';

    expect($sanitizer->clean($html))->toBe($html)
        ->and($sanitizer->clean('<details open=""><summary>S</summary><div data-type="details-content"><p>x</p></div></details>'))
        ->toBe('<details open=""><summary>S</summary><div data-type="details-content"><p>x</p></div></details>')
        ->and($sanitizer->clean('<div class="x"><p>a</p></div><div data-type="other"><p>b</p></div>'))->toBe('<p>a</p><p>b</p>')
        ->and($sanitizer->clean('<div data-type="details-content"><p>a</p></div><summary>s</summary>'))->toBe('<p>a</p><p>s</p>');
});

it('keeps nested details', function () {
    $html = '<details><summary>Outer</summary><div data-type="details-content"><p>a</p>'
        .'<details open=""><summary>Inner</summary><div data-type="details-content"><table><tbody><tr><td>c</td></tr></tbody></table>'
        .'<figure data-align="start"><img data-media-id="5" alt=""><figcaption>cap</figcaption></figure></div></details>'
        .'</div></details>';

    expect((new BodySanitizer)->clean($html))->toBe($html)
        ->and((new BodySanitizer)->clean($html, ['bold']))->toBe('<p>Outer</p><p>a</p><p>Inner</p>c<p>cap</p>');
});

it('keeps the details the HTML mode writes, pretty-printed', function () {
    $clean = (new BodySanitizer)->clean("<details>\n  <summary>S</summary>\n  <div data-type=\"details-content\">\n    <p>x</p>\n  </div>\n</details>");

    expect(preg_replace('/>\s+</', '><', (string) $clean))->toBe('<details><summary>S</summary><div data-type="details-content"><p>x</p></div></details>');
});

it('keeps sub, sup, code, pre, hr', function () {
    $html = '<p>H<sub>2</sub>O, x<sup>2</sup>, <code>c</code></p><pre><code>x = 1</code></pre><hr>';

    expect((new BodySanitizer)->clean($html))->toBe($html);
});

it('keeps figures with media images', function () {
    $sanitizer = new BodySanitizer;
    $html = '<figure data-align="end" data-width="50"><img data-media-id="5" alt="A"><figcaption>Caption</figcaption></figure>';

    expect($sanitizer->clean($html))->toBe($html)
        ->and($sanitizer->clean('<figure data-align="left" data-width="33"><img data-media-id="5" alt="A"></figure>'))
        ->toBe('<figure><img data-media-id="5" alt="A"></figure>')
        ->and($sanitizer->clean('<figure><img data-media-id="5" alt="A"><p>after</p></figure>'))
        ->toBe('<figure><img data-media-id="5" alt="A"></figure><p>after</p>')
        ->and($sanitizer->clean('<figure><img data-media-id="x"><figcaption>Lost</figcaption></figure>'))->toBe('<p>Lost</p>')
        ->and($sanitizer->clean('<p>a</p><figcaption>stray</figcaption>'))->toBe('<p>a</p><p>stray</p>');
});

it('keeps valid embeds', function () {
    $sanitizer = new BodySanitizer;
    $youtube = '<figure data-embed="youtube" data-id="dQw4w9WgXcQ"></figure>';
    $vimeo = '<figure data-embed="vimeo" data-id="76979871" data-hash="abc123def0"><figcaption>Film</figcaption></figure>';

    expect($sanitizer->clean($youtube))->toBe($youtube)
        ->and($sanitizer->clean($vimeo))->toBe($vimeo)
        ->and($sanitizer->clean('<figure data-embed="youtube" data-id="dQw4w9WgXcQ"><p>junk</p><figcaption>C</figcaption></figure>'))
        ->toBe('<figure data-embed="youtube" data-id="dQw4w9WgXcQ"><figcaption>C</figcaption></figure>');
});

it('drops embeds that fail the id patterns', function (string $input) {
    expect((new BodySanitizer)->clean('<p>a</p>'.$input))->toBe('<p>a</p>');
})->with([
    'an id that breaks out of the attribute' => ['<figure data-embed="youtube" data-id="x&quot; onload=&quot;alert(1)"></figure>'],
    'an unknown provider' => ['<figure data-embed="evil" data-id="dQw4w9WgXcQ"></figure>'],
    'a youtube id too short' => ['<figure data-embed="youtube" data-id="short"></figure>'],
    'a vimeo id with letters' => ['<figure data-embed="vimeo" data-id="dQw4w9WgXcQ"></figure>'],
    'a youtube embed with a hash' => ['<figure data-embed="youtube" data-id="dQw4w9WgXcQ" data-hash="abc123def0"></figure>'],
    'a vimeo hash that is not hex' => ['<figure data-embed="vimeo" data-id="76979871" data-hash="zzzzzzzz"></figure>'],
    'no id' => ['<figure data-embed="youtube"></figure>'],
    'an id without a provider' => ['<figure data-id="dQw4w9WgXcQ"></figure>'],
]);

it('drops iframes', function () {
    expect((new BodySanitizer)->clean('<p>a</p><iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe>'
        .'<figure data-embed="youtube" data-id="dQw4w9WgXcQ"><iframe src="https://evil.example"></iframe></figure>'))
        ->toBe('<p>a</p><figure data-embed="youtube" data-id="dQw4w9WgXcQ"></figure>');
});

it('strips markup of buttons the field does not enable', function () {
    $html = '<h2>T</h2><p style="text-align: center"><strong>b</strong> H<sub>2</sub>O</p>'
        .'<table><tbody><tr><td>cell</td></tr></tbody></table>'
        .'<figure data-embed="youtube" data-id="dQw4w9WgXcQ"><figcaption>Video</figcaption></figure>'
        .'<details><summary>S</summary><div data-type="details-content"><p>x</p></div></details>';

    $clean = (new BodySanitizer)->clean($html, ['bold']);

    expect($clean)->toBe('<p>T</p><p><strong>b</strong> H2O</p>cell<p>Video</p><p>S</p><p>x</p>')
        ->and((new BodySanitizer)->clean($html, ['bold']))->toBe($clean);
});

it('keeps only the alignments a field enables', function () {
    $sanitizer = new BodySanitizer;

    expect($sanitizer->clean('<p style="text-align: center">a</p><p style="text-align: end">b</p>', ['alignCenter']))
        ->toBe('<p style="text-align: center">a</p><p>b</p>');
});

it('turns headings the field does not offer into paragraphs', function () {
    expect((new BodySanitizer)->clean('<h1>One</h1><h2 style="text-align: center">Two</h2><h3>Three</h3><h5>Five</h5>', ['h3', 'alignCenter']))
        ->toBe('<p>One</p><p style="text-align: center">Two</p><h3>Three</h3><p>Five</p>');
});

it('cleans pasted office markup', function () {
    $word = '<p class="MsoNormal" style="margin:0cm;font-family:Calibri"><span style="font-family:&quot;Times New Roman&quot;;color:#333">Hello</span> '
        .'<font face="Arial" color="red"><b>world</b></font><o:p></o:p></p>'
        .'<p class="MsoNormal" align="center" style="text-align:center"><span lang="UK">Центр</span></p>'
        .'<table class="MsoTableGrid" border="1" style="border-collapse:collapse"><tr><td width="200" valign="top" style="width:150pt">'
        .'<p class="MsoNormal">cell</p><table><tr><td>inner</td></tr></table></td></tr></table>';

    $clean = (string) (new BodySanitizer)->clean($word);

    expect($clean)->toBe('<p>Hello world</p><p style="text-align: center">Центр</p>'
        .'<table><tbody><tr><td><p>cell</p><table><tbody><tr><td>inner</td></tr></tbody></table></td></tr></tbody></table>')
        ->and($clean)->not->toContain('class=', 'font', 'span', 'Mso', 'align=', 'border', 'width')
        ->and((new BodySanitizer)->clean($clean))->toBe($clean);
});

it('keeps data-wrap only as true on a start or end figure', function (string $input, string $expected) {
    expect((new BodySanitizer)->clean($input))->toBe($expected);
})->with([
    'start' => ['<figure data-align="start" data-wrap="true"><img data-media-id="5" alt=""></figure>', '<figure data-align="start" data-wrap="true"><img data-media-id="5" alt=""></figure>'],
    'end with a width' => ['<figure data-align="end" data-width="25" data-wrap="true"><img data-media-id="5" alt=""></figure>', '<figure data-align="end" data-width="25" data-wrap="true"><img data-media-id="5" alt=""></figure>'],
    'another value' => ['<figure data-align="start" data-wrap="yes"><img data-media-id="5" alt=""></figure>', '<figure data-align="start"><img data-media-id="5" alt=""></figure>'],
    'centred' => ['<figure data-align="center" data-wrap="true"><img data-media-id="5" alt=""></figure>', '<figure data-align="center"><img data-media-id="5" alt=""></figure>'],
    'not aligned' => ['<figure data-wrap="true"><img data-media-id="5" alt=""></figure>', '<figure><img data-media-id="5" alt=""></figure>'],
    'an unknown alignment' => ['<figure data-align="left" data-wrap="true"><img data-media-id="5" alt=""></figure>', '<figure><img data-media-id="5" alt=""></figure>'],
]);

it('stores a video figure without an image figure\'s placement', function () {
    expect((new BodySanitizer)->clean('<figure data-embed="youtube" data-id="dQw4w9WgXcQ" data-wrap="true" data-align="start" data-width="50"></figure>'))
        ->toBe('<figure data-embed="youtube" data-id="dQw4w9WgXcQ"></figure>');
});

it('drops data-wrap with the images of a field without attachFiles', function () {
    expect((new BodySanitizer)->clean('<p>a</p><figure data-align="start" data-wrap="true"><img data-media-id="5" alt=""></figure>', ['bold']))
        ->toBe('<p>a</p>');
});
