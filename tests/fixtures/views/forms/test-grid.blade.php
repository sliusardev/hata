<div class="grid grid-cols-2 gap-6" wire:key="{{ $keyPrefix }}-grid-{{ $index }}" data-test="test-grid">
    @foreach ($container->children() as $field)
        @include('hata::partials.admin.forms.field', ['field' => $field])
    @endforeach
</div>
