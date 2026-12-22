{{-- The trackers added in code (a Placeholder of AnalyticsSettingsPage): they load and ask as the ones above do. --}}
<flux:text size="sm" data-test="analytics-from-code">{{ __('hata::site_settings.analytics.from_code', ['names' => implode(', ', $this->fromCode())]) }}</flux:text>
