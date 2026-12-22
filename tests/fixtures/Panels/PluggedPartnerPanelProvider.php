<?php

namespace Tests\Fixtures\Panels;

use App\Hata\Panels\PartnerPanelProvider;
use Hata\Panels\Panel;
use Tests\Fixtures\Resources\NoteResource;

/**
 * The partner panel with the same plugin as `PluggedAdminPanelProvider`, given the notes alone.
 */
class PluggedPartnerPanelProvider extends PartnerPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)->plugin(new RecordingPlugin(resources: [NoteResource::class]));
    }
}
