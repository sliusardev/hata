{{--
    A button that copies a text to the clipboard, over HTTPS and plain HTTP (resources/js/copy-text.js), and says so in a
    toast; where the browser refuses, the toast asks to select the text. Attributes go to the Flux button.

    @prop text   the text to copy
    @prop label  the button's text; without it an icon with the name in its tooltip
    @prop size   the Flux button's size
--}}
@props(['text', 'label' => null, 'size' => 'sm'])

<flux:button
    :size="$size"
    icon="clipboard"
    :aria-label="$label ?? __('hata::common.copy.action')"
    :tooltip="$label === null ? __('hata::common.copy.action') : null"
    x-data="{ text: {{ Illuminate\Support\Js::from($text) }}, done: {{ Illuminate\Support\Js::from(__('hata::common.copy.done')) }}, failed: {{ Illuminate\Support\Js::from(__('hata::common.copy.failed')) }} }"
    x-on:click.stop="copyText(text).then((copied) => window.Hata.notify({ title: copied ? done : failed, status: copied ? 'success' : 'danger' }))"
    {{ $attributes }}
>{{ $label }}</flux:button>
