@extends('mail.layout')

@section('preheader', 'Your six-digit sign-in code is ready to use.')
@section('eyebrow', 'SIGN-IN VERIFICATION')
@section('context', 'You received this email because a sign-in verification code was requested for this account.')

@section('heading')
    Your sign-in code
@endsection

@section('content')
    @php
        $palette = $emailBrand['palette'];
    @endphp
    <p style="margin:0 0 16px;font-family:Arial, Helvetica, sans-serif;font-size:16px;line-height:25px;color:{{ $palette['body'] }};">Enter this six-digit code to finish signing in:</p>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;border-collapse:collapse;">
        <tr>
            <td style="padding:16px 24px;background-color:{{ $palette['tint'] }};border:1px solid {{ $palette['border'] }};border-radius:6px;font-family:'Courier New', Courier, monospace;font-size:32px;line-height:40px;font-weight:bold;letter-spacing:0.25em;color:{{ $palette['ink'] }};">{{ $code }}</td>
        </tr>
    </table>
    @include('mail.partials.notice', ['lines' => [
        'This code expires in '.$expiresInMinutes.' minutes, at '.$expires.'.',
        'If you did not request this code, ignore this email and do not share the code with anyone.',
    ]])
@endsection
