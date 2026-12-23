{{--
    What the head of a sign-in page needs, in each of Hata's layouts and in a theme's `auth.blade.php` (`@hataAuthHead`): the
    admin's head (title, icons, CSS and scripts, the site's colours) and noindex. With `$layers` (a theme) the order of
    the CSS layers is named first, with a place for the theme's own CSS, `site`: over the browser's defaults, under the
    form's styles.
--}}
@if ($layers ?? false)
    <style>@layer properties, theme, base, site, components, utilities;</style>
@endif
@include('hata::partials.head', ['title' => $title ?? null, 'authPage' => true])
<meta name="robots" content="noindex">
