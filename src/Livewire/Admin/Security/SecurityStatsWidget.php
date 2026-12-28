<?php

namespace Hata\Livewire\Admin\Security;

use Hata\Models\SecurityEvent;
use Hata\Models\SignUp;
use Hata\Security\MailPause;
use Hata\Security\SecurityEventType;
use Hata\Widgets\StatsOverviewWidget;
use Hata\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/**
 * The numbers over the State tab of the Security cluster.
 */
final class SecurityStatsWidget extends StatsOverviewWidget
{
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return Auth::user()?->can('security.view') === true;
    }

    protected function getStats(): array
    {
        $refusals = SecurityEvent::query()
            ->whereIn('type', [SecurityEventType::SignUpLimit, SecurityEventType::SignUpCeiling, SecurityEventType::ResetLimit, SecurityEventType::ResetCeiling, SecurityEventType::ConfirmLimit, SecurityEventType::SignInLimit, SecurityEventType::Bot, SecurityEventType::BotCheck])
            ->where('last_at', '>', now()->subDay())
            ->sum('count');

        return [
            Stat::make((string) __('hata::security.stats.hour'), SignUp::query()->where('created_at', '>', now()->subHour())->count())->icon('user-plus'),
            Stat::make((string) __('hata::security.stats.day'), SignUp::query()->where('created_at', '>', now()->subDay())->count())->icon('users'),
            Stat::make((string) __('hata::security.stats.refused'), (int) $refusals)->icon('no-symbol'),
            Stat::make((string) __('hata::security.stats.waiting'), array_sum(app(MailPause::class)->waiting()))->icon('envelope'),
        ];
    }
}
