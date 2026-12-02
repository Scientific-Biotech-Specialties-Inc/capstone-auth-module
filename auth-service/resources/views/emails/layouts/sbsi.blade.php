<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subjectLine ?? config('app.name', 'SBSI') }}</title>
</head>
<body style="margin:0; padding:0; background-color:#F8F9FA; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color:#1E293B; -webkit-font-smoothing:antialiased;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8F9FA; width:100%; padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; background-color:#FFFFFF; border:1px solid #E2E8F0; border-radius:10px; overflow:hidden; box-shadow:0 4px 16px rgba(37,37,120,0.08);">
                    <tr>
                        <td style="background-color:#252578; border-bottom:4px solid #2E85D8; padding:24px 32px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td>
                                        <div style="font-size:20px; font-weight:700; letter-spacing:0.5px; color:#FFFFFF; line-height:1.2;">
                                            {{ $app_name ?? config('app.name', 'SBSI') }}
                                        </div>
                                        <div style="font-size:12px; color:#C7D2FE; margin-top:4px;">
                                            Scientific Biotech Specialties, Inc. &middot; Identity &amp; Access Portal
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px;">
                            @yield('content')

                            @if (!empty($actionUrl) && !empty($actionLabel))
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:28px 0 24px 0;">
                                    <tr>
                                        <td align="center" style="border-radius:6px; background-color:#252578;">
                                            <a href="{{ $actionUrl }}" target="_blank" rel="noopener" style="display:inline-block; padding:13px 26px; font-size:15px; font-weight:600; color:#FFFFFF; text-decoration:none; border-radius:6px; background-color:#252578; border:1px solid #252578;">
                                                {{ $actionLabel }}
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                                <p style="margin:0 0 16px 0; font-size:12px; line-height:1.6; color:#64748B;">
                                    If the button above does not work, copy and paste this link into your browser:<br>
                                    <a href="{{ $actionUrl }}" style="color:#2E85D8; text-decoration:underline; word-break:break-all;">{{ $actionUrl }}</a>
                                </p>
                            @endif

                            @hasSection('security_note')
                                <div style="margin-top:20px; padding:14px 16px; background-color:#F8FAFC; border-left:3px solid #2E85D8; border-radius:4px; font-size:13px; line-height:1.5; color:#464651;">
                                    @yield('security_note')
                                </div>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#F8FAFC; border-top:1px solid #E2E8F0; padding:18px 32px; font-size:12px; line-height:1.5; color:#64748B;">
                            <div>&copy; {{ date('Y') }} {{ $app_name ?? config('app.name', 'SBSI') }} &middot; Scientific Biotech Specialties, Inc.</div>
                            <div style="margin-top:4px;">This is an automated security notification. Please do not reply directly to this email.</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
