@extends('mail.layout')

@section('preheader', 'You have a new notification in your LMS inbox.')
@section('eyebrow', 'LMS NOTIFICATION')
@section('heading', 'You have a new notification')
@section('context', 'You received this email because notifications are enabled for your LMS account.')

@section('content')
    @php
        $palette = $emailBrand['palette'];
    @endphp
    <p style="margin:0 0 16px;font-family:Arial, Helvetica, sans-serif;font-size:16px;line-height:25px;color:{{ $palette['body'] }};">Sign in to the LMS to view your inbox and read the full notice.</p>
    @include('mail.partials.button', ['url' => $inboxUrl, 'label' => 'Open your inbox'])
    <p style="margin:0 0 16px;font-family:Arial, Helvetica, sans-serif;font-size:13px;line-height:20px;color:{{ $palette['muted'] }};">Or copy this link into your browser:</p>
    <p style="margin:0 0 16px;font-family:Arial, Helvetica, sans-serif;font-size:13px;line-height:20px;color:{{ $palette['body'] }};word-break:break-all;">{{ $inboxUrl }}</p>
    @include('mail.partials.notice', ['lines' => ['For your privacy, this email does not include the notice content.']])
@endsection
