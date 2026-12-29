@extends('mail.layout')

@section('preheader', 'Your invitation to join '.$emailBrand['portal'].' is ready to accept.')
@section('eyebrow', 'ACCOUNT INVITATION')
@section('context', 'You received this email because an account invitation was issued to this address.')

@section('heading')
    Set up your {{ $role }} account
@endsection

@section('content')
    @php
        $palette = $emailBrand['palette'];
    @endphp
    <p style="margin:0 0 16px;font-family:Arial, Helvetica, sans-serif;font-size:16px;line-height:25px;color:{{ $palette['body'] }};">Hello {{ $fullName }},</p>
    <p style="margin:0 0 16px;font-family:Arial, Helvetica, sans-serif;font-size:16px;line-height:25px;color:{{ $palette['body'] }};">You have been invited to join {{ $emailBrand['portal'] }} as {{ $role }}. Accept this invitation to set your password and activate your account:</p>
    @include('mail.partials.button', ['url' => $acceptUrl, 'label' => 'Accept invitation', 'raw' => true])
    <p style="margin:0 0 16px;font-family:Arial, Helvetica, sans-serif;font-size:13px;line-height:20px;color:{{ $palette['muted'] }};">Or copy this link into your browser:</p>
    <p style="margin:0 0 16px;font-family:Arial, Helvetica, sans-serif;font-size:13px;line-height:20px;color:{{ $palette['body'] }};word-break:break-all;">{!! $acceptUrl !!}</p>
    @include('mail.partials.notice', ['lines' => [
        'This link expires on '.$expires.'.',
        'If you were not expecting this invitation, ignore this email; the link becomes unusable after that time.',
    ]])
@endsection
