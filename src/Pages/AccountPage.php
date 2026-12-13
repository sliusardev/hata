<?php

namespace Hata\Pages;

/**
 * A page of the Account cluster (`AccountCluster`, `/settings/<slug>`, route `account.<slug>`): one of the signed-in
 * user's own pages, open to every signed-in user (no permission, no `admin.access`). Hata's are Profile, Language,
 * Security and Appearance (`Hata\Livewire\Account\*`); a site's page in the cluster may extend it, or set `cluster()`
 * and `permission()` itself.
 */
abstract class AccountPage extends Page
{
    public function cluster(): ?string
    {
        return AccountCluster::class;
    }

    public function permission(): ?string
    {
        return null;
    }

    public function navigationGroup(): string
    {
        return 'account';
    }
}
