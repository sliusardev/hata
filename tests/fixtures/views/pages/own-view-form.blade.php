<section class="w-full space-y-6" data-test="own-view-form">
    <x-hata::admin.page-header heading="Motto">
        <x-slot:actions>
            <flux:button type="submit" form="page-form" variant="primary">Save</flux:button>
        </x-slot:actions>
    </x-hata::admin.page-header>

    {{ $this->form }}
</section>
