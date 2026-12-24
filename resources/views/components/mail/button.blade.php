@props(['url'])
<p style="margin:20px 0 0;">
    <a href="{{ $url }}" style="display:inline-block;padding:10px 18px;border-radius:8px;background-color:#18181b;font-size:14px;line-height:20px;font-weight:500;color:#ffffff;text-decoration:none;">{{ $slot }}</a>
</p>
