{{--
    Site settings → Appearance (a Placeholder of AppearanceSettingsPage): the live preview of the colours. The inline
    <style> holds the scheme in the form (`previewCss()`) and overrides the saved one from <head> while the page is
    open. Alpine watches the four colour fields in `$wire.data` and, 250 ms after the last change, asks the page for
    the new CSS once (a renderless call: the answer is the CSS, nothing is drawn again).
--}}
@php($previewCss = $this->previewCss())
<div
    x-data="{
        css: @js($previewCss),
        key: null,
        timer: null,
        follow(next) {
            if (this.key === null || this.key === next) {
                this.key = next;

                return;
            }

            this.key = next;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.$wire.previewCss().then((css) => { if (typeof css === 'string') this.css = css; }), 250);
        },
    }"
    x-effect="follow(JSON.stringify([$wire.data.color_scheme, $wire.data.color_accent, $wire.data.color_gray, $wire.data.color_tint_sidebar]))"
    data-test="color-preview"
>
    <style x-text="css">{!! $previewCss !!}</style>
    <flux:callout icon="eye" variant="secondary" :heading="__('hata::site_settings.colors.preview_hint')" />
</div>
