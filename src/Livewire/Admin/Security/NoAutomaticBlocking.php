<?php

namespace Hata\Livewire\Admin\Security;

use Hata\Widgets\NoticeWidget;

/**
 * Over the blocked addresses: Hata blocks nobody by itself, and why.
 */
final class NoAutomaticBlocking extends NoticeWidget
{
    protected ?string $message = 'hata::security.blocked.by_hand';

    protected string $color = 'info';
}
