<?php

namespace Hata\Livewire\Admin\Settings;

use Closure;
use Hata\Actions\Settings\UpdateSiteSettings;
use Hata\Analytics\BuiltInTrackers;
use Hata\Analytics\Tracker;
use Hata\Blocks\MenuLink;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Hata;
use Hata\Livewire\Admin\Settings\Concerns\KeepsTextsPerLanguage;
use Hata\Pages\SettingsPage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/**
 * The Analytics tab of Site settings (`/admin/settings/analytics`, `admin.pages.analytics-settings`): the numbers of
 * Google Analytics, Google Tag Manager and the Facebook (Meta) Pixel, and the banner that asks a visitor first.
 */
final class AnalyticsSettingsPage extends SettingsPage
{
    use KeepsTextsPerLanguage;

    /**
     * The numbers, by their setting: the tracker's name in `BuiltInTrackers::PATTERNS`.
     */
    private const array NUMBERS = ['analytics_google' => 'google', 'analytics_gtm' => 'gtm', 'analytics_meta' => 'meta'];

    public function title(): string
    {
        return (string) __('hata::site_settings.analytics.heading');
    }

    public function navigationIcon(): string
    {
        return 'chart-bar';
    }

    public function navigationSort(): int
    {
        return 57;
    }

    public function form(): array
    {
        $numbers = [];

        foreach (self::NUMBERS as $key => $name) {
            $numbers[] = TextInput::make($key)
                ->label("hata::site_settings.analytics.{$name}")
                ->helperText("hata::site_settings.analytics.{$name}_hint")
                ->rules([$this->numberRule($name)]);
        }

        if ($this->fromCode() !== []) {
            $numbers[] = Placeholder::make('analytics_from_code')->blade('hata::partials.admin.settings.analytics-from-code');
        }

        return [
            Section::make('hata::site_settings.analytics.trackers')->description('hata::site_settings.analytics.trackers_hint')->schema($numbers),
            Section::make('hata::site_settings.analytics.consent_heading')->schema([
                Toggle::make('analytics_consent')
                    ->label('hata::site_settings.analytics.consent')
                    ->helperText('hata::site_settings.analytics.consent_hint'),
                Textarea::make('analytics_consent_text')
                    ->label('hata::site_settings.analytics.text')
                    ->helperText('hata::site_settings.analytics.text_hint')
                    ->translatable()
                    ->maxLength(500)
                    ->visibleJs("\$get('analytics_consent')"),
                TextInput::make('analytics_privacy_link')
                    ->label('hata::site_settings.analytics.privacy')
                    ->helperText('hata::site_settings.analytics.privacy_hint')
                    ->translatable()
                    ->rules([$this->linkRule()])
                    ->visibleJs("\$get('analytics_consent')"),
            ]),
        ];
    }

    /**
     * The names of the trackers added in code that are on, for the note under the numbers.
     *
     * @return list<string>
     */
    public function fromCode(): array
    {
        $own = array_map(fn (Tracker $tracker): string => $tracker->key, BuiltInTrackers::all());

        return array_values(array_map(
            fn (Tracker $tracker): string => (string) __($tracker->label),
            array_filter(Hata::trackers()->active(), fn (Tracker $tracker): bool => ! in_array($tracker->key, $own, true)),
        ));
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach (array_keys(self::NUMBERS) as $key) {
            if (is_string($data[$key] ?? null)) {
                $data[$key] = self::number($data[$key]);
            }
        }

        return $data;
    }

    protected function persist(array $changed): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        foreach (['analytics_consent_text' => 'consent_text', 'analytics_privacy_link' => 'privacy_link'] as $key => $config) {
            if (array_key_exists($key, $changed)) {
                $changed[$key] = $this->perLanguage("hata.analytics.{$config}", $changed[$key]);
            }
        }

        app(UpdateSiteSettings::class)->handle($actor, $changed);
    }

    /**
     * A number as it is stored: the services write them in capitals.
     */
    private static function number(string $value): string
    {
        return mb_strtoupper(trim($value));
    }

    private function numberRule(string $name): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($name): void {
            if (! is_scalar($value) || preg_match(BuiltInTrackers::PATTERNS[$name], self::number((string) $value)) !== 1) {
                $fail("hata::site_settings.analytics.{$name}_invalid")->translate();
            }
        };
    }

    private function linkRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! MenuLink::isAllowedUrl($value)) {
                $fail('hata::site_settings.analytics.privacy_invalid')->translate();
            }
        };
    }
}
