{{--
    An HTML form that sends to this one, to copy into a page (a Placeholder of FormResource): the names of the fields are
    free, and `_gotcha` is the trap that catches bots. A form that asks for the
    check for robots has its widget here. Receives $record, saved.
--}}
@php
    $botCheck = $record->bot_check ? app(Hata\Contracts\BotCheck::class)->snippet('form') : '';
    $example = implode("\n", [
        '<form action="'.$record->url().'" method="post">',
        '    <label>'.__('hata::inbox.forms.example.name').' <input type="text" name="name" required></label>',
        '    <label>'.__('hata::inbox.forms.example.email').' <input type="email" name="email" required></label>',
        '    <label>'.__('hata::inbox.forms.example.message').' <textarea name="message" required></textarea></label>',
        '    <input type="text" name="_gotcha" tabindex="-1" autocomplete="off" aria-hidden="true" hidden>',
        ...($botCheck === '' ? [] : ['    '.str_replace("\n", "\n    ", $botCheck)]),
        '    <button type="submit">'.__('hata::inbox.forms.example.send').'</button>',
        '</form>',
    ]);
@endphp
<div class="space-y-3">
    <pre class="overflow-x-auto rounded-lg border border-zinc-200 bg-zinc-50 p-4 text-xs leading-relaxed text-zinc-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300" tabindex="0" data-test="form-example"><code>{{ $example }}</code></pre>
    <x-hata::admin.copy-button :text="$example" :label="__('hata::common.copy.action')" />
</div>
