<?php

namespace Hata\Themes;

use Hata\Contracts\AdminUser;
use Illuminate\Http\Request;

/**
 * The preview of an inactive theme: a user with `themes.manage` keeps a theme's key in their session, and the public
 * pages they open are drawn by that theme (`Themes::current()` asks key()), under a strip, with `noindex` and
 * `no-store`. Everyone else is unaffected and pays nothing: key() reads the session only when the request came with a
 * session cookie and the session has started, and resolves the user only when the session holds a key. Stateless; the
 * state is the session value.
 */
final readonly class ThemePreview
{
    public const string SESSION_KEY = 'hata.theme_preview';

    public function __construct(
        private ThemeRepository $repository,
        private Themes $themes,
    ) {}

    /**
     * Start previewing a theme: the user may manage themes, the key names a listed, unbroken theme other than the
     * stored one, and the theme can be put in use (its code is loaded here, behind the guard, so a theme that fails to
     * boot is refused with its reason in `Themes::failure()`; one that boots drops a failure recorded earlier, so a
     * fixed theme previews at once). Refused, too, when another theme's code was already put
     * in use in this request: two themes' code in one request could declare one function twice.
     */
    public function start(AdminUser $user, string $key): bool
    {
        if (! $user->can('themes.manage') || $key === $this->themes->activeKey()) {
            return false;
        }

        $theme = $this->repository->find($key);
        $using = $this->themes->using()?->key();

        if ($theme === null || $theme->isBroken() || ($using !== null && $using !== $key) || ! $this->themes->use($theme)) {
            return false;
        }

        session()->put(self::SESSION_KEY, $key);

        // it boots now: an old failure record would drop the preview on the themes page and keep its old reason
        $this->themes->forgetFailure($key);

        return true;
    }

    /**
     * A theme's name as the admin shows it: a `theme::` line read from its lang files as data, else the folder key.
     */
    public static function name(ThemeManifest $theme): string
    {
        $name = (new ThemeTexts)->text($theme, $theme->name) ?? $theme->key;

        return str_starts_with($name, 'theme::') ? $theme->key : $name;
    }

    public function stop(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    /**
     * The previewed theme's key: only when the request came with the session cookie, its session has started, the
     * stored value is a key and the user may manage themes; else null. Never starts a session. Whether the theme still
     * exists and works is the caller's to check (a missing or broken one is ignored).
     */
    public function key(Request $request): ?string
    {
        if (! $request->cookies->has((string) config('session.cookie')) || ! $request->hasSession()) {
            return null;
        }

        $session = $request->session();

        if (! $session->isStarted()) {
            return null;
        }

        $key = $session->get(self::SESSION_KEY);

        if (! $this->repository->isKey($key)) {
            return null;
        }

        $user = $request->user();

        return $user instanceof AdminUser && $user->can('themes.manage') ? $key : null;
    }

    /**
     * Drop the session value when it no longer names a usable theme (not a key, the folder gone, the manifest broken,
     * a failure to boot recorded in the last day, or the stored theme itself). Called by the themes page, so a stale preview ends on the next visit there.
     */
    public function forgetUnusable(): void
    {
        $session = session();

        if (! $session->has(self::SESSION_KEY)) {
            return;
        }

        $key = $session->get(self::SESSION_KEY);
        $theme = $this->repository->isKey($key) ? $this->repository->find($key) : null;

        // a theme that failed to be put in use (recorded in the last day) would leave an invisible preview
        if ($theme === null || $theme->isBroken() || $key === $this->themes->activeKey() || $this->themes->failure($key) !== null) {
            $this->stop();
        }
    }
}
