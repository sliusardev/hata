<section class="w-full space-y-6" data-test="makers-overview">
    <x-hata::admin.page-header heading="Makers overview" description="Every maker with its machines">
        <x-slot:actions>
            <flux:button variant="primary" icon="arrow-down-tray" data-test="makers-export">Export</flux:button>
        </x-slot:actions>
    </x-hata::admin.page-header>

    <x-hata::admin.table :columns="$columns" :records="$records" :sort-by="$sort" :direction="$dir" />
</section>
