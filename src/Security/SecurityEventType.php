<?php

namespace Hata\Security;

/**
 * What the site's security writes down (`SecurityEvent`).
 */
enum SecurityEventType: string
{
    case SignUpLimit = 'sign_up_limit';
    case SignUpCeiling = 'sign_up_ceiling';
    /** No refusal: the trail to whoever used up the site's ceiling. */
    case ResetRequest = 'reset_request';
    case ResetLimit = 'reset_limit';
    case ResetCeiling = 'reset_ceiling';
    case ConfirmLimit = 'confirm_limit';
    case SignInLimit = 'sign_in_limit';
    case Bot = 'bot';
    case BotCheck = 'bot_check';
    case MailPaused = 'mail_paused';
    case MailResumed = 'mail_resumed';
    case AddressBlocked = 'address_blocked';
    case AddressUnblocked = 'address_unblocked';
    case AccountsDeleted = 'accounts_deleted';
    case ImpersonationStarted = 'impersonation_started';
    case ImpersonationEnded = 'impersonation_ended';

    /**
     * The name in the current language.
     */
    public function label(): string
    {
        return (string) __('hata::security.events.'.$this->value);
    }
}
