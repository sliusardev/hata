@props(['tone' => 'plain'])
<span {{ $attributes->class(['badge', 'badge--'.$tone]) }}>{{ $slot }}</span>
