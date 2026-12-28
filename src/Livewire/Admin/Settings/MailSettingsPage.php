<?php

namespace Hata\Livewire\Admin\Settings;

use Hata\Actions\Settings\UpdateSiteSettings;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Notifications\Notification;
use Hata\Pages\SettingsPage;
use Hata\Security\MailPause;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * The Email tab of Site settings (`/admin/settings/mail`, `admin.pages.mail-settings`): the sender, the sending method
 * ("server" keeps the mailer of `.env`, "smtp" uses the SMTP fields, shown only then, without a request) and a test
 * email. Choosing SMTP stores the whole connection, so it never half-follows `.env`; choosing the server method
 * removes every SMTP setting (`UpdateSiteSettings`). The password is a secret: never sent to the browser, stored
 * encrypted when typed, kept when left empty.
 *
 * Cost: nothing beyond the shared settings page (no query of its own).
 */
final class MailSettingsPage extends SettingsPage
{
    /**
     * The fields that only mean something with the SMTP mailer, stored together when it is chosen.
     *
     * @var list<string>
     */
    private const array SMTP_FIELDS = ['mail_host', 'mail_port', 'mail_scheme', 'mail_username'];

    public function title(): string
    {
        return (string) __('hata::site_settings.mail.heading');
    }

    public function navigationIcon(): string
    {
        return 'envelope';
    }

    public function navigationSort(): int
    {
        return 50;
    }

    public function form(): array
    {
        $smtp = "\$get('mail_mailer') === 'smtp'";
        // with the server mailer the SMTP fields are hidden: they are neither validated nor stored
        $requiredWithSmtp = 'required_if:data.mail_mailer,smtp';
        $onlyWithSmtp = 'exclude_unless:data.mail_mailer,smtp';

        return [
            TextInput::make('mail_from_address')->label('hata::site_settings.mail.from_address')->email()->required(),
            TextInput::make('mail_from_name')->label('hata::site_settings.mail.from_name')->required(),
            Select::make('mail_mailer')
                ->label('hata::site_settings.mail.mailer')
                ->options(['server' => 'hata::site_settings.mail.mailer_server', 'smtp' => 'hata::site_settings.mail.mailer_smtp'])
                ->required(),
            Section::make('hata::site_settings.mail.mailer_smtp')->visibleJs($smtp)->columns(6)->schema([
                TextInput::make('mail_host')->label('hata::site_settings.mail.host')->placeholder('smtp.example.com')->rules([$onlyWithSmtp, $requiredWithSmtp])->columnSpan(3),
                TextInput::make('mail_port')->label('hata::site_settings.mail.port')->placeholder('587')->integer()->rules([$onlyWithSmtp, $requiredWithSmtp, 'between:1,65535'])->columnSpan(1),
                Select::make('mail_scheme')
                    ->label('hata::site_settings.mail.scheme')
                    ->options(['smtp' => 'hata::site_settings.mail.scheme_starttls', 'smtps' => 'hata::site_settings.mail.scheme_ssl'])
                    ->rules([$onlyWithSmtp, $requiredWithSmtp])
                    ->columnSpan(2),
                TextInput::make('mail_username')->label('hata::site_settings.mail.username')->rules([$onlyWithSmtp])->columnSpan(3),
                $this->passwordField()->rules([$onlyWithSmtp])->columnSpan(3),
            ]),
            Section::make('hata::site_settings.mail.send_test')->schema([
                Placeholder::make('send_test_email')->blade('hata::partials.admin.settings.test-email'),
            ]),
        ];
    }

    /**
     * "server" keeps the mailer from `.env`; "smtp" fills the SMTP fields with the connection in effect.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $smtp = app(SiteSettings::class)->has('mail_mailer');

        $data['mail_mailer'] = $smtp ? 'smtp' : 'server';
        $data['mail_host'] = $smtp ? config('mail.mailers.smtp.host') : null;
        $data['mail_port'] = $smtp ? config('mail.mailers.smtp.port') : null;
        $data['mail_scheme'] = $smtp && config('mail.mailers.smtp.scheme') === 'smtps' ? 'smtps' : 'smtp';
        $data['mail_username'] = $smtp ? config('mail.mailers.smtp.username') : null;

        return $data;
    }

    /**
     * Choosing the SMTP mailer stores the whole connection, not only the fields that differ from the form's start.
     */
    protected function changedData(array $data): array
    {
        $changed = parent::changedData($data);

        if (($data['mail_mailer'] ?? null) !== 'smtp') {
            // typed into the hidden SMTP card and switched back: never stored while the server mailer is chosen
            return array_diff_key($changed, array_flip([...self::SMTP_FIELDS, 'mail_password']));
        }

        if (($changed['mail_mailer'] ?? null) !== 'smtp') {
            return $changed;
        }

        $together = [];

        // in the form's order, as the changed keys are
        foreach ($data as $key => $value) {
            if (array_key_exists($key, $changed) || in_array($key, self::SMTP_FIELDS, true)) {
                $together[$key] = $changed[$key] ?? $value;
            }
        }

        return $together;
    }

    protected function persist(array $changed): void
    {
        $actor = Auth::user();

        if (! $actor instanceof HataUser) {
            throw new AuthorizationException;
        }

        app(UpdateSiteSettings::class)->handle($actor, $changed);
    }

    /**
     * Sends a test email to the current user with the saved mail settings (not the unsaved form); a transport error
     * shows in a danger toast. The page's guard has checked `settings.edit` for this request.
     */
    public function sendTestEmail(): void
    {
        $user = Auth::user();

        if (! $user instanceof HataUser) {
            throw new AuthorizationException;
        }

        $email = (string) $user->getAttribute('email');
        $site = (string) config('app.name');

        try {
            // it goes though the mail is paused: whether the mail works is what one asks before resuming it
            app(MailPause::class)->letThrough(fn () => Mail::raw(
                (string) __('hata::site_settings.mail.test_body', ['site' => $site]),
                fn (Message $message): Message => $message->to($email)->subject((string) __('hata::site_settings.mail.test_subject', ['site' => $site])),
            ));
        } catch (TransportExceptionInterface $exception) {
            Notification::make()->title(__('hata::site_settings.mail.test_failed', ['error' => $exception->getMessage()]))->danger()->send();

            return;
        }

        Notification::make()->title(__('hata::site_settings.mail.test_sent', ['email' => $email]))->success()->send();
    }

    /**
     * The SMTP password: a secret, with "leave empty to keep it" while one is stored.
     */
    private function passwordField(): TextInput
    {
        $field = TextInput::make('mail_password')->label('hata::site_settings.mail.password')->password()->revealable();

        return app(SiteSettings::class)->has('mail_password') ? $field->helperText('hata::site_settings.mail.password_keep') : $field;
    }
}
