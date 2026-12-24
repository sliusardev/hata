{{-- A letter's page: the brand, the heading, the content and a footer. Tables and inline styles, light only. --}}
@props(['heading' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $heading }}</title>
    <style>
        @media only screen and (max-width: 620px) {
            .hata-mail-edge { padding-left: 0 !important; padding-right: 0 !important; }
            .hata-mail-cell { padding-left: 20px !important; padding-right: 20px !important; }
            .hata-mail-row th, .hata-mail-row td { display: block !important; width: 100% !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f4f5;">
    <tr>
        <td align="center" class="hata-mail-edge" style="padding:32px 16px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background-color:#ffffff;border:1px solid #e4e4e7;border-radius:12px;">
                <tr>
                    <td class="hata-mail-cell" style="padding:28px 32px 8px;">
                        <p style="margin:0 0 4px;font-size:13px;line-height:20px;color:#71717a;">{{ config('app.name') }}</p>
                        @if ($heading !== null)
                            <h1 style="margin:0;font-size:20px;line-height:28px;font-weight:600;color:#18181b;">{{ $heading }}</h1>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="hata-mail-cell" style="padding:8px 32px 28px;font-size:15px;line-height:22px;color:#18181b;word-break:break-word;">{{ $slot }}</td>
                </tr>
                @isset($footer)
                    <tr>
                        <td class="hata-mail-cell" style="padding:16px 32px;border-top:1px solid #e4e4e7;font-size:13px;line-height:20px;color:#71717a;">{{ $footer }}</td>
                    </tr>
                @endisset
            </table>
        </td>
    </tr>
</table>
</body>
</html>
