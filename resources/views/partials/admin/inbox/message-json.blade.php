{{--
    The message as it is stored: the fields in the order they were sent, as JSON, to read or to copy (a Placeholder of
    FormMessageResource). A stranger's text: printed escaped. Receives $record.
--}}
@php
    $json = (string) json_encode((object) $record->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
@endphp
<div class="space-y-3">
    <pre class="overflow-x-auto rounded-lg border border-zinc-200 bg-zinc-50 p-4 text-xs leading-relaxed text-zinc-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300" tabindex="0" data-test="message-json"><code>{{ $json }}</code></pre>
    <x-hata::admin.copy-button :text="$json" :label="__('hata::common.copy.action')" />
</div>
