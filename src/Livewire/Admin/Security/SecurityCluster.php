<?php

namespace Hata\Livewire\Admin\Security;

use Hata\Pages\Cluster;

/**
 * "Site security" in the group "Administration" (docs/specs/security.md, "The page"): State, Events, Blocked addresses,
 * Sign-ups. The key `security` is the account's own page's.
 */
final class SecurityCluster extends Cluster
{
    public function key(): string
    {
        return 'site-security';
    }

    public function title(): string
    {
        return (string) __('hata::security.title');
    }

    public function navigationIcon(): string
    {
        return 'shield-check';
    }

    public function navigationGroup(): string
    {
        return 'administration';
    }

    public function navigationSort(): int
    {
        return 38;
    }
}
