<?php

namespace Hata\Livewire\Admin\Settings;

use Closure;
use Hata\Actions\Settings\UpdateSiteSettings;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Livewire\Admin\Settings\Concerns\KeepsTextsPerLanguage;
use Hata\Pages\SettingsPage;
use Hata\Support\Localization\Countries;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * The Company tab of Site settings (`/admin/settings/company`, `admin.pages.company-settings`): who the site belongs to,
 * its contacts and its address, read by search engines on the home page (`SiteSchema`) and by themes (`hata_company()`).
 */
final class CompanySettingsPage extends SettingsPage
{
    use KeepsTextsPerLanguage;

    /**
     * The fields with a value per line, and those with a text per language: the setting's name after `company_`.
     */
    private const array LISTS = ['phones', 'links'];

    private const array TEXTS = ['street', 'city', 'region'];

    public function title(): string
    {
        return (string) __('hata::site_settings.company.heading');
    }

    public function navigationIcon(): string
    {
        return 'building-office';
    }

    public function navigationSort(): int
    {
        return 15;
    }

    public function form(): array
    {
        return [
            Section::make('hata::site_settings.company.about')->description('hata::site_settings.company.about_hint')->schema([
                Select::make('company_type')
                    ->label('hata::site_settings.company.type')
                    ->helperText('hata::site_settings.company.type_hint')
                    ->options([
                        'Organization' => 'hata::site_settings.company.types.organization',
                        'LocalBusiness' => 'hata::site_settings.company.types.local_business',
                    ])
                    ->required(),
                TextInput::make('company_legal_name')
                    ->label('hata::site_settings.company.legal_name')
                    ->helperText('hata::site_settings.company.legal_name_hint'),
            ]),
            Section::make('hata::site_settings.company.contacts')->schema([
                Textarea::make('company_phones')
                    ->label('hata::site_settings.company.phones')
                    ->helperText('hata::site_settings.company.phones_hint')
                    ->maxLength(500)
                    ->rules([$this->eachLine('phones', fn (string $line): bool => preg_match('/^\+?[\d\s().-]{3,30}$/', $line) === 1 && preg_match('/\d{3}/', (string) preg_replace('/\D/', '', $line)) === 1)]),
                TextInput::make('company_email')->label('hata::site_settings.company.email')->email(),
                Textarea::make('company_links')
                    ->label('hata::site_settings.company.links')
                    ->helperText('hata::site_settings.company.links_hint')
                    ->maxLength(2000)
                    ->rules([$this->eachLine('links', fn (string $line): bool => Str::isUrl($line, ['http', 'https']))]),
            ]),
            Section::make('hata::site_settings.company.address')->description('hata::site_settings.company.address_hint')->schema([
                TextInput::make('company_street')->label('hata::site_settings.company.street')->translatable(),
                TextInput::make('company_city')->label('hata::site_settings.company.city')->translatable(),
                TextInput::make('company_region')->label('hata::site_settings.company.region')->translatable(),
                TextInput::make('company_postal_code')->label('hata::site_settings.company.postal_code')->maxLength(20),
                Select::make('company_country')->label('hata::site_settings.company.country')->options(Countries::names()),
            ]),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach (self::LISTS as $name) {
            $lines = $data["company_{$name}"] ?? null;
            $data["company_{$name}"] = is_array($lines) ? implode("\n", array_filter($lines, is_string(...))) : '';
        }

        return $data;
    }

    protected function persist(array $changed): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        foreach (self::LISTS as $name) {
            if (array_key_exists("company_{$name}", $changed)) {
                $changed["company_{$name}"] = self::lines($changed["company_{$name}"]) ?: null;
            }
        }

        foreach (self::TEXTS as $name) {
            if (array_key_exists("company_{$name}", $changed)) {
                $changed["company_{$name}"] = $this->perLanguage("hata.company.{$name}", $changed["company_{$name}"]);
            }
        }

        app(UpdateSiteSettings::class)->handle($actor, $changed);
    }

    /**
     * The field's lines, without blanks and repeats. The spaces and dashes a text editor or a web page puts into a
     * number (non-breaking, narrow, long) become plain ones: they look right, so nobody could see why they are refused.
     *
     * @return list<string>
     */
    private static function lines(mixed $text): array
    {
        $text = is_string($text) ? (string) preg_replace(['/\R/u', '/\p{Zs}/u', '/[\x{2010}-\x{2015}\x{2212}]/u'], ["\n", ' ', '-'], $text) : '';
        $lines = explode("\n", $text);

        return array_values(array_unique(array_filter(array_map(trim(...), $lines), fn (string $line): bool => $line !== '')));
    }

    /**
     * Every line of the field passes, else the first that does not is named.
     *
     * @param  Closure(string): bool  $passes
     */
    private function eachLine(string $name, Closure $passes): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($name, $passes): void {
            foreach (self::lines($value) as $line) {
                if (! $passes($line)) {
                    $fail("hata::site_settings.company.{$name}_invalid")->translate(['value' => Str::limit($line, 60)]);

                    return;
                }
            }
        };
    }
}
