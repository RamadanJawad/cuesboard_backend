@extends('emails.layout')
@section('title', 'Cuesboard | Competition payment link')
@section('content')
<p style="margin:0 0 12px;color:#6f1730;font-size:11px;font-weight:700;letter-spacing:2px;">REGISTRATION PAYMENT</p>
<h1 style="margin:0 0 18px;color:#241f21;font-size:28px;line-height:1.25;letter-spacing:-0.4px;">Complete your registration.</h1>
<p style="margin:0 0 16px;">Hello <bdi dir="auto">{{ $playerName }}</bdi>,</p><p style="margin:0 0 16px;">Your registration for <strong><bdi dir="auto">{{ $competitionName }}</bdi></strong> is waiting for payment.</p>
<p style="margin:0 0 24px;">Entry fee: <strong><bdi dir="auto">{{ $entryFeeAmount }} {{ $currency }}</bdi></strong></p>
@include('emails.partials.button', ['url' => $paymentLink, 'label' => 'Continue to payment'])
<p style="margin:24px 0 16px;">After completing payment, sign in to Cuesboard and upload your payment screenshot to this registration. An organizer will review the proof before confirming your place.</p>
<p style="margin:0;color:#62595b;font-size:14px;line-height:1.65;">If you did not request this registration, you can safely ignore this email.</p>
@endsection
