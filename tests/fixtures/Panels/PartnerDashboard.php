<?php

namespace Tests\Fixtures\Panels;

use Hata\Pages\Dashboard;

/**
 * The partner panel's own dashboard: it keeps the key `dashboard`, listed in that panel's `pages()` only.
 */
class PartnerDashboard extends Dashboard
{
    public function title(): string
    {
        return 'Partner board';
    }
}
