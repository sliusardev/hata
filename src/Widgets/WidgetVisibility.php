<?php

namespace Hata\Widgets;

use Hata\Contracts\HataUser;
use Illuminate\Support\Facades\Auth;

/**
 * A widget class's `canView()`, asked once per request for each user: the dashboard reads it when it lists its
 * widgets (`DashboardWidget::make()`'s permission) and when its grid draws them (`WidgetGrid`), so it is remembered
 * for the rest of the request. Asked as the user given: it reads the signed-in user, so for another user that user is
 * signed in for the call and the signed-in one put back. Scoped: a new request asks again.
 */
final class WidgetVisibility
{
    /**
     * @var array<string, bool>
     */
    private array $answers = [];

    /**
     * @param  class-string<Widget>  $class
     */
    public function canView(string $class, ?HataUser $user = null): bool
    {
        $current = Auth::user();
        $user ??= $current instanceof HataUser ? $current : null;
        $key = $class.'|'.($user?->getAuthIdentifier() ?? '');

        return $this->answers[$key] ??= $this->ask($class, $user, $current);
    }

    /**
     * @param  class-string<Widget>  $class
     */
    private function ask(string $class, ?HataUser $user, mixed $current): bool
    {
        if ($user === null || $current === $user) {
            return $class::canView();
        }

        Auth::setUser($user);

        try {
            return $class::canView();
        } finally {
            $current !== null ? Auth::setUser($current) : Auth::forgetUser();
        }
    }
}
