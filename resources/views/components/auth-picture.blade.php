{{-- The picture of the sign-in pages, filling the box it is in: decoration, so with no text for a screen reader. --}}
@props(['image'])
<img src="{{ $image->url() }}" alt="" {{ $attributes->class('absolute inset-0 size-full object-cover') }} data-test="auth-picture" />
