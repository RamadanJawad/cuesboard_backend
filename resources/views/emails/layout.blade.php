@php
    $emailLocale = (string) app()->getLocale();
    $emailIsRtl = str_starts_with($emailLocale, 'ar');
    $emailAlignment = $emailIsRtl ? 'right' : 'left';
@endphp
<!doctype html>
<html lang="{{ $emailLocale }}" dir="{{ $emailIsRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>@yield('title')</title>
    <style>
        @media only screen and (max-width: 600px) {
            .email-outer-padding { padding: 24px 12px !important; }
            .email-content-padding { padding: 30px 24px !important; }
            .email-header-padding { padding-bottom: 18px !important; }
            .email-footer-padding { padding-top: 20px !important; }
        }
        @media (prefers-color-scheme: dark) {
            .email-page { background-color: #171416 !important; }
            .email-card { background-color: #fffdfa !important; }
            .email-footer-copy { color: #d8cdd1 !important; }
            .email-footer-copy strong,
            .email-footer-copy a { color: #f0dce2 !important; }
        }
    </style>
</head>
<body class="email-page" style="margin:0;padding:0;background-color:#f4f2ef;color:#241f21;font-family:Arial,Helvetica,sans-serif;-webkit-text-size-adjust:100%;">
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" bgcolor="#f4f2ef" class="email-page" style="width:100%;background-color:#f4f2ef;">
        <tr>
            <td align="center" class="email-outer-padding" style="padding:44px 16px;">
                <!--[if mso]>
                <table role="presentation" align="center" cellpadding="0" cellspacing="0" border="0" width="600"><tr><td>
                <![endif]-->
                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;max-width:600px;">
                    <tr><td height="3" bgcolor="#b98a53" style="height:3px;line-height:3px;font-size:0;background-color:#b98a53;">&nbsp;</td></tr>
                    <tr>
                        <td align="{{ $emailAlignment }}" class="email-header-padding" style="padding:22px 4px 24px;">
                            <a href="https://cuesboard.com" style="display:inline-block;text-decoration:none;border:0;">
                                <img src="{{ config('mail.brand.logo_url') }}" alt="Cuesboard" width="150" style="display:block;width:150px;max-width:100%;height:auto;border:0;outline:none;text-decoration:none;">
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td bgcolor="#fffdfa" class="email-card" style="background-color:#fffdfa;border:1px solid #e7e1de;border-radius:8px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;">
                                <tr>
                                    <td align="{{ $emailAlignment }}" dir="{{ $emailIsRtl ? 'rtl' : 'ltr' }}" class="email-content-padding" style="padding:42px 44px;color:#241f21;font-size:16px;line-height:1.7;word-wrap:break-word;word-break:break-word;overflow-wrap:anywhere;">
                                        @yield('content')
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td align="{{ $emailAlignment }}" dir="{{ $emailIsRtl ? 'rtl' : 'ltr' }}" class="email-footer email-footer-padding" style="padding:24px 4px 0;color:#62595b;font-size:12px;line-height:1.7;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-top:1px solid #e7e1de;">
                                <tr><td align="{{ $emailAlignment }}" class="email-footer-copy" style="padding-top:18px;color:#62595b;font-size:12px;line-height:1.7;">
                                    <strong style="color:#4e1023;">Cuesboard</strong> — The home of cue sports.<br>
                                    © {{ date('Y') }} Cuesboard &nbsp;·&nbsp; <a href="https://cuesboard.com" style="color:#6f1730;text-decoration:underline;">cuesboard.com</a>
                                </td></tr>
                            </table>
                        </td>
                    </tr>
                </table>
                <!--[if mso]>
                </td></tr></table>
                <![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
