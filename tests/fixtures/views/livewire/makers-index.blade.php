<?php

use Hata\Livewire\Admin\ResourceListPage;
use Livewire\Attributes\Layout;

new #[Layout('hata::layouts.app')] class extends ResourceListPage {
    public function render(): mixed
    {
        return $this->view()->title('Our makers');
    }
}; ?>

<section data-test="custom-makers-index">
    <h1>Our makers</h1>
    <p>{{ $this->records->total() }} makers</p>
</section>
