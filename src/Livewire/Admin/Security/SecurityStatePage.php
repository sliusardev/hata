<?php

namespace Hata\Livewire\Admin\Security;

use Hata\Actions\Action;
use Hata\Contracts\BotCheck;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Models\ChannelConnection;
use Hata\Pages\SettingsPage;
use Hata\Security\AttackNotice;
use Hata\Security\MailPause;
use Hata\Security\Turnstile;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Renderless;

/**
 * The State tab of the Security cluster: whether people may sign up and whether the mail goes, the letters that could not
 * be sent, the limits, the keys of the check for robots and whom an attack is told. `security.view` reads it, `security.manage` changes it.
 *
 * Cost: on the page's own requests, a query for the channels, two or three for the letters, one for who paused.
 */
final class SecurityStatePage extends SettingsPage
{
    private const string SITE_KEY = 'security_turnstile_site_key';

    private const string SECRET = 'security_turnstile_secret';

    public function title(): string
    {
        return (string) __('hata::security.state.title');
    }

    public function navigationIcon(): string
    {
        return 'shield-check';
    }

    public function navigationSort(): int
    {
        return 10;
    }

    public function cluster(): string
    {
        return SecurityCluster::class;
    }

    public function slug(): string
    {
        return 'state';
    }

    public function permission(): string
    {
        return 'security.view';
    }

    public function getHeaderWidgets(): array
    {
        return [SecurityStatsWidget::class];
    }

    protected function formReadOnly(): bool
    {
        return Auth::user()?->can('security.manage') !== true;
    }

    public function form(): array
    {
        $failed = app(MailPause::class)->failed() !== [];

        return [
            Placeholder::make('proxy')->label(false)->blade('hata::partials.admin.security.proxy-warning')->visible(fn (): bool => self::behindUntrustedProxy()),
            Section::make('hata::security.state.now')->schema([
                Placeholder::make('mail')->label(false)->blade('hata::partials.admin.security.mail-state'),
                Toggle::make('registration_enabled')->label('hata::site_settings.access.registration')->helperText('hata::security.state.registration_hint'),
            ]),
            ...($failed ? [Section::make('hata::security.failed.title')->schema([
                Placeholder::make('failed')->label(false)->blade('hata::partials.admin.security.failed-letters'),
            ])] : []),
            Section::make('hata::security.limits.title')->description('hata::security.limits.description')->schema([
                self::limit('security_sign_ups_per_visitor'),
                self::limit('security_sign_ups_per_hour'),
                self::limit('security_resets_per_visitor'),
                self::limit('security_resets_per_hour'),
                self::limit('security_sign_in_failures'),
                self::limit('security_mails_per_minute', 1),
            ]),
            Section::make('hata::security.bot_check.title')->description('hata::security.bot_check.description')->schema([
                TextInput::make(self::SITE_KEY)->label('hata::security.bot_check.site_key')->maxLength(100),
                TextInput::make(self::SECRET)
                    ->label('hata::security.bot_check.secret')
                    ->helperText(match (true) {
                        app(SiteSettings::class)->has(self::SECRET) => 'hata::security.bot_check.secret_keep',
                        filled(config('hata.security.turnstile.secret')) => 'hata::security.bot_check.secret_env',
                        default => 'hata::security.bot_check.secret_hint',
                    })
                    ->password()
                    ->revealable()
                    ->maxLength(100),
                Placeholder::make('bot_check')->label(false)->blade('hata::partials.admin.security.bot-check')->visible(fn (): bool => app(BotCheck::class)->isActive()),
            ]),
            Section::make('hata::security.notice.title')->description('hata::security.notice.description')->schema([
                CheckboxList::make(AttackNotice::CHANNELS)
                    ->label('hata::security.notice.channels')
                    ->options(fn (): array => self::channels()->mapWithKeys(fn (ChannelConnection $channel): array => [$channel->id => $channel->name])->all())
                    ->descriptions(fn (): array => self::channels()->where('type', 'email')->mapWithKeys(fn (ChannelConnection $channel): array => [$channel->id => (string) __('hata::security.state.email_waits')])->all())
                    ->emptyLabel('hata::security.notice.no_channels'),
            ]),
        ];
    }

    public function getHeaderActions(): array
    {
        // built at registration too, before there are routes
        $here = fn (): string => route('admin.pages.security-state');

        return [
            Action::make('pauseMail')
                ->label('hata::security.pause.action')
                ->icon('pause')
                ->color('danger')
                ->button()
                ->authorize('security.manage')
                ->visible(fn (): bool => ! app(MailPause::class)->isOn())
                ->requiresConfirmation()
                ->modalHeading('hata::security.pause.heading')
                ->modalDescription('hata::security.pause.description')
                ->modalSubmitActionLabel('hata::security.pause.action')
                // a full load, so the bar over every screen is there at once
                ->successRedirectUrl($here)
                ->action(function (HataUser $user): string {
                    app(MailPause::class)->on($user);

                    return (string) __('hata::security.pause.done');
                }),
            Action::make('resumeMail')
                ->label('hata::security.resume.action')
                ->icon('play')
                ->color('primary')
                ->button()
                ->authorize('security.manage')
                ->visible(fn (): bool => app(MailPause::class)->isOn())
                ->modalHeading('hata::security.resume.heading')
                ->modalDescription('hata::security.resume.description')
                ->modalSubmitActionLabel('hata::security.resume.action')
                ->successRedirectUrl($here)
                ->schema(fn (): array => [self::kindsToDelete(app(MailPause::class)->waiting())])
                ->fillForm(['delete' => []])
                ->action(function (array $data, HataUser $user): string {
                    app(MailPause::class)->off($user, array_values((array) ($data['delete'] ?? [])));

                    return (string) __('hata::security.resume.done');
                }),
            Action::make('retryFailed')
                ->label('hata::security.failed.retry')
                ->icon('arrow-path')
                ->inMenu()
                ->authorize('security.manage')
                ->visible(fn (): bool => app(MailPause::class)->failed() !== [])
                ->successRedirectUrl($here)
                ->action(fn (): string => trans_choice('hata::security.failed.retried', app(MailPause::class)->retryFailed())),
            Action::make('deleteFailed')
                ->label('hata::security.failed.delete')
                ->icon('trash')
                ->color('danger')
                ->inMenu()
                ->authorize('security.manage')
                ->visible(fn (): bool => app(MailPause::class)->failed() !== [])
                ->requiresConfirmation()
                ->modalHeading('hata::security.failed.delete_heading')
                ->modalDescription(fn (): string => trans_choice('hata::security.failed.delete_text', array_sum(app(MailPause::class)->failed())))
                ->modalSubmitActionLabel('hata::security.failed.delete')
                ->successRedirectUrl($here)
                ->action(fn (): string => trans_choice('hata::security.failed.deleted', app(MailPause::class)->deleteFailed())),
        ];
    }

    /**
     * Tries the answer of the page's own widget with the saved keys: `works`, `refused` or `unknown` (Cloudflare is silent).
     */
    #[Renderless]
    public function tryBotCheck(string $answer): string
    {
        Gate::authorize('security.manage');

        return match (app(Turnstile::class)->accepts($answer)) {
            true => 'works',
            false => 'refused',
            null => 'unknown',
        };
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // a channel deleted since is no option any more
        $known = self::channels()->pluck('id')->map(strval(...))->all();

        return [...$data, AttackNotice::CHANNELS => array_values(array_intersect($known, array_map(strval(...), (array) $data[AttackNotice::CHANNELS])))];
    }

    /**
     * A key that does not work would refuse everybody, so the secret is asked of Cloudflare, and a new site key needs its own.
     */
    protected function beforeSave(array $changed): bool
    {
        Gate::authorize('security.manage');

        $siteKey = array_key_exists(self::SITE_KEY, $changed) ? $changed[self::SITE_KEY] : config('hata.security.turnstile.site_key');
        $secret = $changed[self::SECRET] ?? null;

        [$field, $problem] = match (true) {
            filled($secret) && blank($siteKey) => [self::SITE_KEY, 'site_key_missing'],
            blank($secret) && filled($changed[self::SITE_KEY] ?? null) => [self::SECRET, 'secret_again'],
            filled($secret) && app(Turnstile::class)->refusesSecret((string) $secret) => [self::SECRET, 'secret_wrong'],
            default => [null, null],
        };

        if ($field !== null) {
            throw ValidationException::withMessages(['data.'.$field => __('hata::security.bot_check.'.$problem)]);
        }

        return true;
    }

    protected function persist(array $changed): void
    {
        Gate::authorize('security.manage');

        // without its site key the secret is of no use
        if (array_key_exists(self::SITE_KEY, $changed) && blank($changed[self::SITE_KEY])) {
            $changed[self::SECRET] = null;
        }

        parent::persist($changed);
    }

    /**
     * @param  array<string, int>  $waiting
     */
    private static function kindsToDelete(array $waiting): CheckboxList
    {
        return CheckboxList::make('delete')
            ->label('hata::security.resume.delete')
            ->helperText('hata::security.resume.delete_hint')
            ->options(array_combine(array_keys($waiting), array_map(MailPause::label(...), array_keys($waiting))))
            ->descriptions(array_map(fn (int $count): string => trans_choice('hata::security.resume.kind', $count), $waiting))
            ->emptyLabel('hata::security.resume.nothing');
    }

    private static function limit(string $name, int $min = 0): TextInput
    {
        $key = 'hata::security.limits.'.substr($name, strlen('security_'));

        return TextInput::make($name)->label($key)->helperText($key.'_hint')->integer()->rules(["between:{$min},100000"])->required();
    }

    /**
     * @return Collection<int, ChannelConnection>
     */
    private static function channels(): Collection
    {
        return once(fn () => ChannelConnection::query()->where('is_active', true)->orderBy('name')->get());
    }

    /**
     * A proxy that names the visitor stands before the site and is not trusted: everybody then has the proxy's address, and
     * a block of it would lock out all.
     */
    private static function behindUntrustedProxy(): bool
    {
        $request = request();
        $forwarded = array_any(['X-Forwarded-For', 'Forwarded', 'X-Real-IP', 'CF-Connecting-IP'], fn (string $header): bool => $request->headers->has($header));

        return $forwarded && ! $request->isFromTrustedProxy();
    }
}
