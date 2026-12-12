{{--
    The share image's preview on Site settings → General (a Placeholder of SiteSettingsPage): the file chosen in the
    form (`chosenImage`, the stored one for a user without the media library), and a warning under 600 × 315 px.
--}}
@php($chosenImage = $this->chosenImage)
<div class="space-y-3" data-test="share-image">
    <div class="flex h-36 items-center justify-center overflow-hidden rounded-lg border border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800/50">
        @if ($chosenImage)
            <img src="{{ $chosenImage->url() }}" alt="" class="h-full w-full object-contain" data-test="share-image-preview" />
        @else
            <flux:text size="sm">{{ __('hata::site_settings.seo.image_none') }}</flux:text>
        @endif
    </div>

    @if ($chosenImage && ($chosenImage->width < 600 || $chosenImage->height < 315))
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('hata::site_settings.seo.image_small')" data-test="share-image-small" />
    @endif
</div>
