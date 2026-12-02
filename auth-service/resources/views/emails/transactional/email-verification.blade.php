@extends('emails.layouts.sbsi', [
    'subjectLine' => 'Verify Your Email Address',
    'actionUrl' => $verification_url ?? '',
    'actionLabel' => 'Verify Email Address',
])

@section('content')
    <h1 style="margin:0 0 16px 0; font-size:22px; font-weight:700; color:#1E293B; line-height:1.3;">
        Verify Your Email Address
    </h1>

    <p style="margin:0 0 16px 0; font-size:15px; line-height:1.6; color:#464651;">
        Please confirm that
        @if (!empty($email))
            <strong style="color:#1E293B;">{{ $email }}</strong>
        @else
            this email address
        @endif
        belongs to your {{ $app_name ?? config('app.name', 'SBSI') }} account by clicking the button below.
    </p>
@endsection

@section('security_note')
    If you did not request an email verification link, you can safely ignore this message.
@endsection
