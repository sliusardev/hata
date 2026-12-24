{{--
    The placeholders of a message: a click puts one where the cursor was, in the last of the words' fields.
    Receives $record, an OutgoingSetting.
--}}
@php($message = $record === null ? null : Hata\Hata::outbox()->message($record->key))
@if ($message !== null)
    <div
        class="space-y-2"
        data-test="outbox-placeholders"
        x-data="{
            last: null,
            put(text) {
                const field = this.last ?? this.$root.closest('form')?.querySelector('[wire\\:model^=\'data.texts.\']');
                if (! field || field.disabled || field.readOnly) return;
                field.setRangeText(text, field.selectionStart, field.selectionEnd, 'end');
                field.dispatchEvent(new Event('input', { bubbles: true }));
                field.focus();
            },
        }"
        x-on:focusin.window="if ($event.target.getAttribute?.('wire:model')?.startsWith('data.texts.')) last = $event.target"
    >
        <flux:text>{{ __('hata::outbox.hints.placeholders') }}</flux:text>
        <div class="flex flex-wrap gap-2">
            @foreach ($message->placeholders() as $name => $description)
                <flux:button size="xs" type="button" x-on:click="put('{{ '{'.$name.'}' }}')" :title="$description">{{ '{'.$name.'}' }}</flux:button>
            @endforeach
        </div>
    </div>
@endif
