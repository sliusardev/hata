<?php

namespace Hata\Support\Translation;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * Maps literal English strings that vendor packages (Fortify, passkeys, Flux) and Laravel's letters pass to __() onto keys in the `hata::` translations (resources/lang/{locale}/*.php).
 *
 * The project keeps translations in PHP files only (no lang/*.json), so these literals
 * would otherwise never be translated. Registered via Lang::handleMissingKeysUsing().
 *
 * `label()` translates a label Hata prints but did not write (a key or a plain string) without ever returning an array.
 */
class VendorTranslations
{
    /**
     * @var array<string, string>
     */
    public const array KEYS = [
        'The provided password was incorrect.' => 'hata::auth.vendor.password_incorrect',
        'The provided two factor authentication code was invalid.' => 'hata::auth.vendor.two_factor_code_invalid',
        'The provided two factor recovery code was invalid.' => 'hata::auth.vendor.recovery_code_invalid',
        'Invalid credential format.' => 'hata::auth.vendor.invalid_credential_format',
        'Passkey registration session expired. Please try again.' => 'hata::auth.vendor.passkey_registration_expired',
        'Passkey verification session expired. Please try again.' => 'hata::auth.vendor.passkey_verification_expired',
        'Passkey not recognized. It may have been removed from your account.' => 'hata::auth.vendor.passkey_not_recognized',
        'Unable to register passkey. Please try again.' => 'hata::auth.vendor.passkey_register_failed_retry',
        'Unable to register this passkey.' => 'hata::auth.vendor.passkey_register_failed',
        'Unable to verify passkey. Please try again.' => 'hata::auth.vendor.passkey_verify_failed',

        'Hello!' => 'hata::auth.mail.hello',
        'Whoops!' => 'hata::auth.mail.whoops',
        'Regards,' => 'hata::auth.mail.regards',
        'All rights reserved.' => 'hata::auth.mail.rights',
        "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\ninto your web browser:" => 'hata::auth.mail.trouble',
        'Verify your email address' => 'hata::auth.mail.verify_subject',
        'Please click the button below to verify your email address.' => 'hata::auth.mail.verify_line',
        'Verify Email Address' => 'hata::auth.mail.verify_action',
        'If you did not create an account, no further action is required.' => 'hata::auth.mail.verify_ignore',
        'Reset your password' => 'hata::auth.mail.reset_subject',
        'You are receiving this email because we received a password reset request for your account.' => 'hata::auth.mail.reset_line',
        'Reset Password' => 'hata::auth.mail.reset_action',
        'This password reset link will expire in :count minutes.' => 'hata::auth.mail.reset_expires',
        'If you did not request a password reset, no further action is required.' => 'hata::auth.mail.reset_ignore',

        'Character {current} of {total}' => 'hata::common.flux.character_count',
        'Choose file' => 'hata::common.flux.choose_file',
        'Choose files' => 'hata::common.flux.choose_files',
        'Clear input' => 'hata::common.flux.clear_input',
        'Close modal' => 'hata::common.flux.close_modal',
        'Copy to clipboard' => 'hata::common.flux.copy_to_clipboard',
        'files' => 'hata::common.flux.files',
        'No file chosen' => 'hata::common.flux.no_file_chosen',
        'of' => 'hata::common.flux.of',
        'results' => 'hata::common.flux.results',
        'Search...' => 'hata::common.flux.search',
        'Showing' => 'hata::common.flux.showing',
        'to' => 'hata::common.flux.to',
        'Toggle password visibility' => 'hata::common.flux.toggle_password',
        'Toggle sidebar' => 'hata::common.flux.toggle_sidebar',
    ];

    /**
     * Translate a vendor literal or return null when it is not Hata's to answer.
     *
     * @param  array<string, mixed>  $replace
     */
    public static function translate(string $key, array $replace, ?string $locale): ?string
    {
        if (! array_key_exists($key, self::KEYS)) {
            return null;
        }

        $translated = __(self::KEYS[$key], $replace, $locale);

        return is_string($translated) ? $translated : null;
    }

    /**
     * A label that is a translation key or a plain string, translated. A plain word such as "Pages" is read by
     * Laravel as a whole group file when the site has one of that name (`lang/en/pages.php`, and on a
     * case-insensitive filesystem `Pages` finds it too), which `__()` returns as an array; the label is then shown
     * as given. Used wherever Hata prints a label it did not write itself (menu, top bar, titles, lists, forms).
     *
     * @param  array<string, mixed>  $replace
     */
    public static function label(string $label, array $replace = []): string
    {
        $translated = __($label, $replace);

        return is_string($translated) ? $translated : $label;
    }

    /**
     * A field's label at a translation key, as `label()` reads it, except that the line may be a group holding the
     * labels of the field's items (a list's `fields`, a builder's `blocks`): its own label is then the group's
     * `label` line, or without one the headline of the field's name (the key's last segment). The key itself when
     * there is no line.
     */
    public static function fieldLabel(string $key): string
    {
        $label = self::labelAt($key);

        if ($label !== null) {
            return $label;
        }

        // a group with no `label` line (only its items' labels): the headline of the field's name
        return Lang::has($key) ? Str::headline(Str::afterLast($key, '.')) : $key;
    }

    /**
     * The text at a translation key: the line, or the `label` line of a group; null when the site and Hata have none.
     */
    public static function labelAt(string $key): ?string
    {
        if (! Lang::has($key)) {
            return null;
        }

        $translated = __($key);

        if (is_string($translated)) {
            return $translated;
        }

        return is_string($translated['label'] ?? null) ? $translated['label'] : null;
    }
}
