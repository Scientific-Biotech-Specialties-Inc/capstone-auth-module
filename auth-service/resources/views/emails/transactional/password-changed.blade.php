@extends('emails.layouts.sbsi', [
    'subjectLine' => 'Your Password Was Changed',
])

@section('content')
    <h1 style="margin:0 0 16px 0; font-size:22px; font-weight:700; color:#1E293B; line-height:1.3;">
        Your Password Was Changed
    </h1>

    <p style="margin:0 0 16px 0; font-size:15px; line-height:1.6; color:#1E293B;">
        {{ !empty($first_name) ? "Hello {$first_name}," : 'Hello,' }}
    </p>

    <p style="margin:0 0 16px 0; font-size:15px; line-height:1.6; color:#464651;">
        This is a confirmation that the password for your {{ $app_name ?? config('app.name', 'SBSI') }} account
        @if (!empty($email))
            (<strong style="color:#1E293B;">{{ $email }}</strong>)
        @endif
        was successfully changed{{ !empty($changed_at) ? " on {$changed_at}" : '' }}.
    </p>

    <p style="margin:0 0 8px 0; font-size:15px; line-height:1.6; color:#464651;">
        For your security, active sessions have been updated and you can sign in using your new password.
    </p>
@endsection

@section('security_note')
    If you did not make this change, contact your system administrator immediately and reset your password.
@endsection
