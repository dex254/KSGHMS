<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign-in verification code</title>
</head>
<body style="margin:0;padding:0;background:#f6f6f4;font-family:Inter,Segoe UI,Helvetica,Arial,sans-serif;color:#0b0b0b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f6f4;padding:32px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e7e5e4;">
                <tr>
                    <td style="height:4px;background:#7f622c;font-size:0;line-height:0;">&nbsp;</td>
                </tr>
                <tr>
                    <td style="padding:32px 32px 8px;">
                        @include('emails._logo')
                        <p style="margin:0;font-size:12px;font-weight:600;letter-spacing:.16em;text-transform:uppercase;color:#176b45;">{{ config('ksg.system_short_name') }}</p>
                        <p style="margin:8px 0 0;font-size:20px;font-weight:700;color:#7f622c;">{{ config('ksg.institution') }}</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 32px 0;font-size:15px;line-height:1.6;">
                        <p style="margin:0 0 12px;">Dear {{ $user->name }},</p>
                        <p style="margin:0;">Use the verification code below to complete your sign-in. The code expires in {{ $ttlMinutes }} minutes.</p>
                    </td>
                </tr>
                <tr>
                    <td align="center" style="padding:28px 32px;">
                        <div style="display:inline-block;padding:16px 28px;border-radius:12px;background:#f9fadf;border:1px solid #cbd300;font-family:Menlo,Consolas,monospace;font-size:32px;font-weight:700;letter-spacing:10px;color:#0b0b0b;">{{ $code }}</div>
                    </td>
                </tr>
                <tr>
                    <td style="padding:0 32px 32px;font-size:13px;line-height:1.6;color:#525252;">
                        <p style="margin:0 0 10px;"><strong style="color:#176b45;">Security notice:</strong> never share this code with anyone. KSG staff will never ask you for it.</p>
                        <p style="margin:0;">If you did not try to sign in, ignore this email and inform ICT support at {{ config('ksg.support_email') }}.</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 32px;border-top:1px solid #f0efed;font-size:12px;color:#737373;">
                        &copy; {{ now()->year }} {{ config('ksg.institution') }} &middot; {{ config('ksg.system_name') }}
                        <br>{{ config('ksg.powered_by') }}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
