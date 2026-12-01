@extends('emails.layout')
@section('title', 'Reset your Cuesboard password')
@section('content')
<p style="margin:0 0 12px;color:#6f1730;font-size:11px;font-weight:700;letter-spacing:2px;">PASSWORD RESET</p>
<h1 style="margin:0 0 18px;color:#241f21;font-size:28px;line-height:1.25;letter-spacing:-0.4px;">Reset your password.</h1>
<p style="margin:0 0 16px;">Hello <bdi dir="auto">{{ $user->name }}</bdi>,</p><p style="margin:0;">Use the code below to reset your Cuesboard password.</p>
@include('emails.partials.code')
<p style="margin:0;color:#62595b;font-size:14px;line-height:1.65;">This code expires 10 minutes after it was requested. If you didn't request a password reset, you can safely ignore this email.</p>
@endsection
