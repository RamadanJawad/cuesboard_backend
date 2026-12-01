@extends('emails.layout')
@section('title', $isEmailChange ? 'Verify your new Cuesboard email' : 'Verify your Cuesboard account')
@section('content')
<p style="margin:0 0 12px;color:#6f1730;font-size:11px;font-weight:700;letter-spacing:2px;">ACCOUNT VERIFICATION</p>
<h1 style="margin:0 0 18px;color:#241f21;font-size:28px;line-height:1.25;letter-spacing:-0.4px;">{{ $isEmailChange ? 'Verify your new email.' : 'Welcome to Cuesboard.' }}</h1>
@if ($isEmailChange)
<p style="margin:0 0 16px;">Enter the verification code below to confirm your new email address.</p>
@else
<p style="margin:0 0 16px;">You're one step away from completing your account setup.</p><p style="margin:0;">Enter the verification code below to verify your email address.</p>
@endif
@include('emails.partials.code')
<p style="margin:0;color:#62595b;font-size:14px;line-height:1.65;">This code expires 10 minutes after it was requested. If you didn't request this code, you can safely ignore this email.</p>
@endsection
