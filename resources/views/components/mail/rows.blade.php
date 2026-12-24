{{-- name => text, one under the other on a phone. --}}
@props(['rows'])
<table width="100%" cellpadding="0" cellspacing="0" border="0">
    @foreach ($rows as $name => $text)
        <tr class="hata-mail-row">
            <th align="left" valign="top" width="30%" style="padding:8px 16px 8px 0;font-size:14px;line-height:22px;font-weight:500;color:#71717a;">{{ $name }}</th>
            <td valign="top" style="padding:8px 0;font-size:15px;line-height:22px;color:#18181b;">{!! nl2br(e($text)) !!}</td>
        </tr>
    @endforeach
</table>
