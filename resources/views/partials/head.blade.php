{{--
    The head of the admin, the account pages and the sign-in pages. Inside the app layout `$chromePanel` is the panel
    whose chrome is drawn (Panels::chromeFor()) and `$brandName` its name: the panel's assets and colours, else (sign-in,
    a user with no panel) the admin's assets and the site's colours, as before panels.
--}}
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

@php($headBrand = $brandName ?? config('app.name', 'Laravel'))
<title>
    {{ filled($title ?? null) ? \Hata\Support\Translation\VendorTranslations::label($title).' - '.$headBrand : $headBrand }}
</title>

@include('hata::partials.favicons')

@hataFonts

@hataAssets(['resources/css/app.css', 'resources/js/app.js'])
{{ (($chromePanel ?? null)?->assets() ?? app(Hata\Support\Admin\AdminAssets::class))->tags() }}
@include('hata::partials.color-scheme')
@fluxAppearance
