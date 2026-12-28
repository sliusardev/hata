<?php

namespace Hata\Security;

use Hata\Actions\Action;
use Hata\Channels\Deliveries;
use Hata\Hata;
use Hata\Livewire\Admin\Security\SecurityEventsPage;
use Hata\Models\ChannelConnection;
use Hata\Models\SecurityEvent;
use Hata\Notifications\Notification;
use Hata\Support\Permissions\UsersWithPermission;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tells the people when a ceiling of the whole site is reached, once an hour for each: the bell of everyone with
 * `security.manage` and the channels chosen on the Security page. The visitor whose request met the ceiling waits for a
 * few queries, never for a channel: the deliveries go after the answer, and are tried again (`Deliveries`).
 */
final class AttackNotice
{
    /**
     * The channels, a list of ids as text.
     */
    public const string CHANNELS = 'security_notice_channels';

    private const int SECONDS = 3600;

    public function __construct(private readonly SiteSettings $settings, private readonly Deliveries $deliveries) {}

    /**
     * @param  SecurityEventType  $type  a ceiling that `SecurityLog` has just counted
     */
    public function send(SecurityEventType $type): void
    {
        $this->quietly(function () use ($type): void {
            if (! Cache::add('hata-security:notice:'.$type->value, true, self::SECONDS)) {
                return;
            }

            // each by itself: a failing one does not cost the other
            $this->quietly(fn () => $this->ring($type));
            $this->quietly(fn () => $this->tellChannels($type));
        });
    }

    private function ring(SecurityEventType $type): void
    {
        foreach (UsersWithPermission::query('security.manage')->get() as $user) {
            $locale = $user->preferredLocale();

            Notification::make()
                ->title((string) __('hata::security.events.'.$type->value, locale: $locale))
                ->body((string) __('hata::security.notice.body', locale: $locale))
                ->icon('shield-exclamation')
                ->danger()
                ->actions([
                    // where the addresses are: sign-ups are a list of their own
                    $type === SecurityEventType::SignUpCeiling
                        ? Action::make('signUps')->label((string) __('hata::security.notice.sign_ups', locale: $locale))->url(self::url('sign-ups'))->markAsRead()
                        : Action::make('events')->label((string) __('hata::security.notice.events', locale: $locale))->url(self::url('security-events', ['tab' => SecurityEventsPage::BUSIEST]))->markAsRead(),
                    Action::make('pause')->label((string) __('hata::security.notice.pause', locale: $locale))->url(self::url('security-state'))->markAsRead(),
                ])
                ->sendToDatabase($user);
        }
    }

    private function tellChannels(SecurityEventType $type): void
    {
        $chosen = array_filter((array) $this->settings->value(self::CHANNELS), is_numeric(...));
        $event = $chosen === [] ? null : SecurityEvent::query()->where('type', $type)->where('ip', '')->latest('hour')->first();

        if ($event === null) {
            return;
        }

        $this->deliveries->storeWith(
            fn () => ChannelConnection::query()->whereKey($chosen)->where('is_active', true)->orderBy('id')->get(),
            fn (array $rows) => DB::transaction(fn () => $this->deliveries->store($event, $rows)),
        );
        $this->deliveries->dispatch($event);
    }

    /**
     * @param  array<string, string>  $query
     */
    private static function url(string $page, array $query = []): string
    {
        return Hata::panel('admin')->route('pages.'.$page, $query, absolute: false);
    }

    /**
     * @param  callable(): mixed  $callback
     */
    private function quietly(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            // never the exception's own text: it may hold the store's address and password
            Log::warning('The notice of an attack could not be sent.', ['exception' => $exception::class]);
        }
    }
}
