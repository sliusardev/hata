<?php

use Hata\Support\Content\VideoLink;

it('reads the accepted YouTube and Vimeo links', function (string $url, array $expected) {
    expect(VideoLink::parse($url))->toBe($expected);
})->with([
    'youtube watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', ['embed' => 'youtube', 'id' => 'dQw4w9WgXcQ', 'hash' => null]],
    'youtube watch with more parameters' => ['https://youtube.com/watch?v=dQw4w9WgXcQ&t=42s', ['embed' => 'youtube', 'id' => 'dQw4w9WgXcQ', 'hash' => null]],
    'youtube mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', ['embed' => 'youtube', 'id' => 'dQw4w9WgXcQ', 'hash' => null]],
    'youtu.be' => ['https://youtu.be/dQw4w9WgXcQ', ['embed' => 'youtube', 'id' => 'dQw4w9WgXcQ', 'hash' => null]],
    'youtu.be without a scheme' => ['youtu.be/dQw4w9WgXcQ', ['embed' => 'youtube', 'id' => 'dQw4w9WgXcQ', 'hash' => null]],
    'youtube shorts' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', ['embed' => 'youtube', 'id' => 'dQw4w9WgXcQ', 'hash' => null]],
    'youtube live' => ['https://www.youtube.com/live/dQw4w9WgXcQ?si=x', ['embed' => 'youtube', 'id' => 'dQw4w9WgXcQ', 'hash' => null]],
    'youtube embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', ['embed' => 'youtube', 'id' => 'dQw4w9WgXcQ', 'hash' => null]],
    'vimeo' => ['https://vimeo.com/76979871', ['embed' => 'vimeo', 'id' => '76979871', 'hash' => null]],
    'vimeo with www' => ['https://www.vimeo.com/76979871', ['embed' => 'vimeo', 'id' => '76979871', 'hash' => null]],
    'unlisted vimeo' => ['https://vimeo.com/76979871/abc123def4', ['embed' => 'vimeo', 'id' => '76979871', 'hash' => 'abc123def4']],
    'vimeo player with a hash' => ['https://player.vimeo.com/video/76979871?h=abc123def4', ['embed' => 'vimeo', 'id' => '76979871', 'hash' => 'abc123def4']],
    'vimeo player' => ['https://player.vimeo.com/video/76979871', ['embed' => 'vimeo', 'id' => '76979871', 'hash' => null]],
]);

it('refuses other links', function (string $url) {
    expect(VideoLink::parse($url))->toBeNull();
})->with([
    'another host' => ['https://evil.com/watch?v=dQw4w9WgXcQ'],
    'a look-alike host' => ['https://youtube.com.evil.com/watch?v=dQw4w9WgXcQ'],
    'a youtube id too short' => ['youtube.com/watch?v=short'],
    'a youtube watch without an id' => ['https://www.youtube.com/watch'],
    'a youtube channel' => ['https://www.youtube.com/@channel'],
    'javascript' => ['javascript:alert(1)'],
    'data' => ['data:text/html,x'],
    'a vimeo id with letters' => ['https://vimeo.com/abcdefg'],
    'a vimeo hash that is not hex' => ['https://vimeo.com/76979871/zzzzzzzz'],
    'a vimeo channel path' => ['https://vimeo.com/channels/staffpicks/76979871'],
    'empty' => [''],
]);

it('gives the privacy-friendly player of an embed', function () {
    expect(VideoLink::playerUrl('youtube', 'dQw4w9WgXcQ'))->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
        ->and(VideoLink::playerUrl('vimeo', '76979871'))->toBe('https://player.vimeo.com/video/76979871?dnt=1')
        ->and(VideoLink::playerUrl('vimeo', '76979871', 'abc123def4'))->toBe('https://player.vimeo.com/video/76979871?dnt=1&h=abc123def4')
        ->and(VideoLink::playerUrl('youtube', 'short'))->toBeNull()
        ->and(VideoLink::playerUrl('evil', 'dQw4w9WgXcQ'))->toBeNull();
});
