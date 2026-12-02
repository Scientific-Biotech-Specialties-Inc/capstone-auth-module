@extends('emails.layouts.sbsi', [
    'subjectLine' => 'Reset Your Password',
    'actionUrl' => $reset_url ?? '',
    'actionLabel' => 'Reset Password',
])

@section('content')
    <h1 style="margin:0 0 16px 0; font-size:22px; font-weight:700; color:#1E293B; line-height:1.3;">
        Reset Your Password
    </h1>

    <p style="margin:0 0 16px 0; font-size:15px; line-height:1.6; color:#464651;">
        @if (!empty($email))
            We received a request to reset the password for your {{ $app_name ?? config('app.name', 'SBSI') }} account (<strong style="color:#1E293B;">{{ $email }}</strong>).
        @else
            We received a request to reset the password for your {{ $app_name ?? config('app.name', 'SBSI') }} account.
        @endif
    </p>

    <p style="margin:0 0 8px 0; font-size:15px; line-height:1.6; color:#464651;">
        Click the button below to choose a new password. This link will expire in <strong style="color:#1E293B;">15 minutes</strong>.
    </p>
@endsection

@section('security_note')
    If you did not request a password reset, no further action is required and your current password remains unchanged.
@endsection
