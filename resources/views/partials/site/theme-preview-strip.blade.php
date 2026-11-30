{{--
    The strip over a public page drawn by a theme that the signed-in user previews (Hata\Themes\ThemePreview); nothing
    for everyone else. Hata's built-in layout includes it; a theme's own layout includes it as the first thing in its
    <body>: @include('hata::partials.site.theme-preview-strip'). Styled inline, since a theme brings its own CSS.
    "Stop preview" is a plain form (the page has no Livewire); "Activate" opens the confirmation on the themes page.
--}}
@php($previewedTheme = app(Hata\Themes\Themes::class)->previewing())
@if ($previewedTheme !== null)
    @php($previewedName = str_starts_with($previewedTheme->name, 'theme::') ? __($previewedTheme->name) : $previewedTheme->name)
    <div data-test="theme-preview-strip" role="region" aria-label="{{ __('hata::themes.preview.strip_label') }}" style="position: relative; z-index: 2147483000; background: #18181b; color: #fafafa; font: 14px/1.4 ui-sans-serif, system-ui, sans-serif; border-bottom: 1px solid #3f3f46;">
        <div style="max-width: 72rem; margin: 0 auto; padding: 10px 16px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 16px;">
            <p style="margin: 0;">{{ __('hata::themes.preview.strip', ['name' => $previewedName]) }} <span style="color: #a1a1aa;">· {{ __('hata::themes.preview.strip_note') }}</span></p>
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
                <form method="POST" action="{{ route('admin.themes.preview.stop') }}" style="margin: 0;">
                    @csrf
                    @method('DELETE')
                    <button type="submit" data-test="theme-preview-stop" style="cursor: pointer; border: 1px solid #52525b; border-radius: 6px; background: transparent; color: inherit; font: inherit; padding: 4px 12px;">{{ __('hata::themes.preview.stop') }}</button>
                </form>
                <a href="{{ route('admin.themes.index', ['activate' => $previewedTheme->key]) }}" data-test="theme-preview-activate" style="border-radius: 6px; background: #fafafa; color: #18181b; font-weight: 600; padding: 5px 12px; text-decoration: none;">{{ __('hata::themes.preview.activate') }}</a>
            </div>
        </div>
    </div>
@endif
