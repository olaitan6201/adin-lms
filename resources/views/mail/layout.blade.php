@php
    $palette = $emailBrand['palette'];
    $logoUrl = isset($message) && $emailBrand['logoBytes'] !== ''
        ? $message->embedData($emailBrand['logoBytes'], $emailBrand['logoName'], 'image/png')
        : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $emailBrand['institution'] }} · Learning portal</title>
    <style>
        @media only screen and (max-width: 479px) {
            .email-frame { padding: 20px 12px !important; }
            .email-masthead { padding: 24px 24px 20px !important; }
            .email-content { padding: 24px !important; }
            .email-footer { padding: 20px 24px 24px !important; }
            .email-masthead-cell { display: block !important; width: 100% !important; }
            .email-masthead-logo { padding: 0 0 12px 0 !important; }
            .email-heading { font-size: 24px !important; line-height: 32px !important; }
            .email-button-wrap { width: 100% !important; }
            .email-button-cell { width: 100% !important; }
            .email-button { display: block !important; width: 100% !important; box-sizing: border-box !important; text-align: center !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;width:100%;background-color:{{ $palette['paper'] }};color:{{ $palette['body'] }};font-family:Arial, Helvetica, sans-serif;font-size:16px;line-height:25px;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;">
    <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">@yield('preheader')</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;background-color:{{ $palette['paper'] }};border-collapse:collapse;">
        <tr>
            <td align="center" class="email-frame" style="padding:32px 16px;">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background-color:{{ $palette['surface'] }};border:1px solid {{ $palette['border'] }};border-top:4px solid {{ $palette['primary'] }};border-radius:8px;border-collapse:separate;">
                    <tr>
                        <td class="email-masthead" style="padding:32px 36px 24px;background-color:{{ $palette['paper'] }};border-bottom:1px solid {{ $palette['border'] }};border-radius:7px 7px 0 0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                                <tr>
                                    @if ($logoUrl !== null)
                                        <td class="email-masthead-cell email-masthead-logo" width="220" valign="middle" style="width:220px;padding:0 20px 0 0;">
                                            <img src="{{ $logoUrl }}" alt="" width="472" height="128" style="display:block;height:40px;width:auto;max-width:220px;border:0;outline:none;text-decoration:none;">
                                        </td>
                                    @endif
                                    <td class="email-masthead-cell" valign="middle">
                                        <span style="display:block;font-family:Georgia, 'Times New Roman', serif;font-size:17px;line-height:24px;color:{{ $palette['ink'] }};">{{ $emailBrand['institution'] }}</span>
                                        <span style="display:block;margin-top:3px;font-family:Arial, Helvetica, sans-serif;font-size:11px;line-height:16px;font-weight:bold;letter-spacing:0.08em;text-transform:uppercase;color:{{ $palette['primary'] }};">Learning portal</span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-content" style="padding:32px 36px;background-color:{{ $palette['surface'] }};">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;">
                                <tr>
                                    <td>
                                        <p style="margin:0 0 8px;font-family:Arial, Helvetica, sans-serif;font-size:11px;line-height:16px;font-weight:bold;letter-spacing:0.08em;text-transform:uppercase;color:{{ $palette['primary'] }};">@yield('eyebrow')</p>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:0 0 20px;">
                                        <h1 class="email-heading" style="margin:0;font-family:Georgia, 'Times New Roman', serif;font-size:28px;line-height:36px;font-weight:normal;color:{{ $palette['ink'] }};">@yield('heading')</h1>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="font-family:Arial, Helvetica, sans-serif;font-size:16px;line-height:25px;color:{{ $palette['body'] }};">
                                        @yield('content')
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-footer" style="padding:24px 36px 32px;border-top:1px solid {{ $palette['border'] }};background-color:{{ $palette['surface'] }};border-radius:0 0 7px 7px;">
                            <p style="margin:0 0 8px;font-family:Georgia, 'Times New Roman', serif;font-size:13px;line-height:20px;color:{{ $palette['muted'] }};">{{ $emailBrand['institution'] }} · Learning portal</p>
                            <p style="margin:0 0 8px;font-family:Arial, Helvetica, sans-serif;font-size:13px;line-height:20px;color:{{ $palette['muted'] }};">@yield('context')</p>
                            <p style="margin:0;font-family:Arial, Helvetica, sans-serif;font-size:13px;line-height:20px;color:{{ $palette['muted'] }};">Automated message; do not reply.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
