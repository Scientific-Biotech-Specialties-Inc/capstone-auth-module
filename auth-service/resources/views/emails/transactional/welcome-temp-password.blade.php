@extends('emails.layouts.sbsi', [
    'subjectLine' => 'Welcome to ' . ($app_name ?? config('app.name', 'SBSI')),
    'actionUrl' => $login_url ?? '',
    'actionLabel' => 'Log In to Your Account',
])

@section('content')
    <h1 style="margin:0 0 16px 0; font-size:22px; font-weight:700; color:#1E293B; line-height:1.3;">
        Welcome to {{ $app_name ?? config('app.name', 'SBSI') }}
    </h1>

    <p style="margin:0 0 16px 0; font-size:15px; line-height:1.6; color:#1E293B;">
        {{ !empty($first_name) ? "Hello {$first_name}," : 'Hello,' }}
    </p>

    <p style="margin:0 0 20px 0; font-size:15px; line-height:1.6; color:#464651;">
        Your account has been created by an administrator. Use the temporary credentials below to sign in to the portal:
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC; border:1px solid #E2E8F0; border-radius:8px; margin-bottom:8px;">
        <tr>
            <td style="padding:16px 20px;">
                <div style="font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:0.5px; color:#64748B; margin-bottom:4px;">
                    Email Address
                </div>
                <div style="font-size:15px; font-weight:600; color:#1E293B; margin-bottom:14px;">
                    {{ $email ?? '' }}
                </div>
                <div style="font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:0.5px; color:#64748B; margin-bottom:4px;">
                    Temporary Password
                </div>
                <div style="display:inline-block; font-family:'Courier New', Courier, monospace; font-size:15px; font-weight:700; color:#252578; background-color:#EEF2FF; border:1px solid #C7D2FE; border-radius:4px; padding:6px 10px;">
                    {{ $temporary_password ?? '' }}
                </div>
            </td>
        </tr>
    </table>
@endsection

@section('security_note')
    For your security, this temporary password expires in <strong>{{ $expiry_hours ?? 48 }} hours</strong> if unused, and you will be required to change it immediately after your first login.
@endsection
