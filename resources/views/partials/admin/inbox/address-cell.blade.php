{{-- A form's address with a button to copy it (FormResource::table()). Receives $record. --}}
<span class="flex items-center gap-1">
    <span class="block max-w-56 truncate text-zinc-500 xl:max-w-sm dark:text-zinc-400" title="{{ $record->url() }}">{{ $record->url() }}</span>
    <x-hata::admin.copy-button :text="$record->url()" size="xs" variant="ghost" data-test="copy-address-{{ $record->id }}" />
</span>
