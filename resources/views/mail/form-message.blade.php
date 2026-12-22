{{--
    The letter about a new message of a public form (FormMessageMail). Receives $heading, $fields (name => text, as typed),
    $pageUrl and $adminUrl (both may be null). Tables and inline styles: mail programs know little else.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f4f5;">
    <tr>
        <td align="center" style="padding:32px 16px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background-color:#ffffff;border:1px solid #e4e4e7;border-radius:12px;">
                <tr>
                    <td style="padding:28px 32px 8px;">
                        <p style="margin:0 0 4px;font-size:13px;line-height:20px;color:#71717a;">{{ config('app.name') }}</p>
                        <h1 style="margin:0;font-size:20px;line-height:28px;font-weight:600;color:#18181b;">{{ $heading }}</h1>
                    </td>
                </tr>
                <tr>
                    <td style="padding:8px 32px 24px;">
                        <table width="100%" cellpadding="0" cellspacing="0" border="0">
                            @foreach ($fields as $name => $text)
                                <tr>
                                    <th align="left" valign="top" width="30%" style="padding:12px 16px 12px 0;border-top:1px solid #f4f4f5;font-size:14px;line-height:22px;font-weight:500;color:#71717a;word-break:break-word;">{{ $name }}</th>
                                    <td valign="top" style="padding:12px 0;border-top:1px solid #f4f4f5;font-size:15px;line-height:22px;color:#18181b;word-break:break-word;">{!! nl2br(e($text)) !!}</td>
                                </tr>
                            @endforeach
                        </table>
                        @if ($adminUrl !== null)
                            <p style="margin:20px 0 0;">
                                <a href="{{ $adminUrl }}" style="display:inline-block;padding:10px 18px;border-radius:8px;background-color:#18181b;font-size:14px;line-height:20px;font-weight:500;color:#ffffff;text-decoration:none;">{{ __('hata::inbox.mail.open') }}</a>
                            </p>
                        @endif
                    </td>
                </tr>
                @if ($pageUrl !== null)
                    <tr>
                        <td style="padding:16px 32px;border-top:1px solid #e4e4e7;font-size:13px;line-height:20px;color:#71717a;word-break:break-all;">{{ __('hata::inbox.mail.page') }}: {{ $pageUrl }}</td>
                    </tr>
                @endif
            </table>
        </td>
    </tr>
</table>
</body>
</html>
