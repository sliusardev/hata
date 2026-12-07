<?php

use Livewire\Attributes\Layout;
use Livewire\Component;

// A site's own edit page that extends no Hata page: it checks no permission itself.
new #[Layout('hata::layouts.app')] class extends Component {
    public string $record = '';

    public function mount(string $record): void
    {
        $this->record = $record;
    }
}; ?>

<section data-test="custom-maker-edit">Maker {{ $record }}</section>
