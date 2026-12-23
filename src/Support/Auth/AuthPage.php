<?php

namespace Hata\Support\Auth;

use Hata\Blocks\BlockView;
use Hata\Models\Media;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Media\MediaAcceptance;
use Hata\Support\Media\MediaDisks;
use Hata\Themes\Themes;
use Hata\Themes\ThemeViews;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * How the six sign-in pages are drawn (`layouts/auth`): the frame around a form that is always Hata's. The theme's
 * `theme::auth` when the theme in use has it, else the layout from the site settings with its picture and texts.
 * Scoped: the picture is read once a request, one query, and only on these pages.
 */
final class AuthPage
{
    /**
     * @var list<string>
     */
    public const array LAYOUTS = ['simple', 'card', 'split'];

    /**
     * Extensions the picture may have.
     *
     * @var list<string>
     */
    public const array IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * The route of each page => the name a theme's view receives as `$page`.
     */
    private const array PAGES = [
        'login' => 'login',
        'register' => 'register',
        'password.request' => 'forgot-password',
        'password.reset' => 'reset-password',
        'password.confirm' => 'confirm-password',
        'two-factor.login' => 'two-factor-challenge',
    ];

    private bool $imageRead = false;

    private ?Media $image = null;

    public function __construct(
        private readonly ThemeViews $views,
        private readonly Themes $themes,
        private readonly ContentLocales $locales,
    ) {}

    /**
     * The whole page as the theme draws it around the form; null when the theme has no view for it, and when its view
     * throws (logged once a day): a theme never locks anyone out of the admin.
     */
    public function themed(Htmlable|string $slot, ?string $title): ?string
    {
        $view = $this->views->auth();

        if ($view === null) {
            return null;
        }

        try {
            return app(BlockView::class)->render($view, [
                'slot' => $slot,
                'title' => $title,
                'page' => $this->page(),
                'image' => $this->image(),
                'heading' => $this->heading(),
                'text' => $this->text(),
            ]);
        } catch (Throwable $e) {
            $this->themes->renderFailed($view, $e);

            return null;
        }
    }

    /**
     * The layout chosen in the site settings, else the config's; an unknown one is `simple`.
     */
    public function layout(): string
    {
        $layout = config('hata.panel.auth.layout');

        return is_string($layout) && in_array($layout, self::LAYOUTS, true) ? $layout : self::LAYOUTS[0];
    }

    /**
     * Which of the pages this is; null on a site's own page that uses the layout.
     */
    public function page(): ?string
    {
        return self::PAGES[(string) request()->route()?->getName()] ?? null;
    }

    /**
     * The picture; null when none is chosen, its file is gone or is not a picture the pages take.
     */
    public function image(): ?Media
    {
        if (! $this->imageRead) {
            $this->imageRead = true;
            $id = config('hata.panel.auth.image');
            $media = is_numeric($id) ? Media::query()->find((int) $id) : null;
            $this->image = $media !== null && self::accepts($media) ? $media : null;
        }

        return $this->image;
    }

    /**
     * Whether a file may be the picture: its format, and its file still in place (a cloud disk is trusted, to save a
     * request, as for the logos).
     */
    private static function accepts(Media $media): bool
    {
        return (new MediaAcceptance('image', self::IMAGE_EXTENSIONS))->allows($media)
            && (MediaDisks::isCloud($media->disk) || Storage::disk($media->disk)->exists($media->path));
    }

    public function heading(): ?string
    {
        return $this->inLanguage('heading');
    }

    public function text(): ?string
    {
        return $this->inLanguage('text');
    }

    /**
     * A text in the page's language, else in the default content language, else null.
     */
    private function inLanguage(string $setting): ?string
    {
        $texts = config("hata.panel.auth.{$setting}");

        foreach (is_array($texts) ? [app()->getLocale(), $this->locales->defaultCode()] : [] as $code) {
            $text = $texts[$code] ?? null;

            if (is_string($text) && trim($text) !== '') {
                return trim($text);
            }
        }

        return null;
    }
}
