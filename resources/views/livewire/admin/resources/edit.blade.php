<?php

use Hata\Livewire\Admin\ResourceFormPage;
use Livewire\Attributes\Layout;

new #[Layout('hata::layouts.app')] class extends ResourceFormPage {
    public function render(): mixed
    {
        return $this->view()->title($this->resource->getRecordTitle($this->record ?? abort(404)));
    }
}; ?>

@include('hata::partials.admin.resources.form')
