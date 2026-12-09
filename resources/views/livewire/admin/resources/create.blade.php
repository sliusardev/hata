<?php

use Hata\Livewire\Admin\ResourceFormPage;
use Livewire\Attributes\Layout;

new #[Layout('hata::layouts.app')] class extends ResourceFormPage {
    public function render(): mixed
    {
        return $this->view()->title(__('hata::resources.form.new', ['label' => $this->resource->modelLabel()]));
    }
}; ?>

@include('hata::partials.admin.resources.form')
