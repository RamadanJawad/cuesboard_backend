@extends('admin.layout')

@section('title', 'Create Management account')

@section('content')
<div class="staff-create-page">
    <div class="page-heading staff-create-heading">
        <div class="staff-create-heading-copy">
            <span class="staff-create-heading-icon">@include('admin.overview._icon', ['name' => 'users'])</span>
            <div><p class="eyebrow">PLATFORM SECURITY</p><h1>Create Management account</h1><p>Management access is granted only through roles assigned by an Admin.</p></div>
        </div>
        <a class="btn staff-create-back" href="{{ route('admin.management-users.index') }}">@include('admin.overview._icon', ['name' => 'arrow'])<span>Back to Management users</span></a>
    </div>

    <form method="POST" action="{{ route('admin.management-users.store') }}" class="panel staff-create-form">@csrf
        <div class="panel-header staff-create-form-header">
            <span class="staff-create-section-icon">@include('admin.overview._icon', ['name' => 'badge'])</span>
            <div><h2>Staff account details</h2><p>Add the account holder’s name and sign-in credentials.</p></div>
            <span class="staff-managed-badge">@include('admin.overview._icon', ['name' => 'shield'])<span>Management account</span></span>
        </div>

        <div class="panel-body staff-create-form-body">
            <div class="staff-account-type-note"><span>@include('admin.overview._icon', ['name' => 'shield'])</span><p><strong>Account type is managed by CueBoard.</strong><small>The account is created as Management. An Admin assigns dashboard access through roles.</small></p></div>

            <section class="staff-create-section" aria-labelledby="staff-create-profile-title">
                <div class="staff-create-section-heading"><span class="staff-create-step">01</span><div><h3 id="staff-create-profile-title">Account information</h3><p>Use the staff member’s name and work email.</p></div></div>
                <div class="staff-create-field-grid">
                    <label class="staff-create-field"><span>Full name <b aria-hidden="true">*</b></span><input class="field" name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="name" placeholder="Enter full name"></label>
                    <label class="staff-create-field"><span>Email address <b aria-hidden="true">*</b></span><div class="staff-create-input-wrap"><span>@include('admin.overview._icon', ['name' => 'mail'])</span><input class="field" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" placeholder="name@company.com"></div></label>
                </div>
            </section>

            <section class="staff-create-section" aria-labelledby="staff-create-password-title">
                <div class="staff-create-section-heading"><span class="staff-create-step">02</span><div><h3 id="staff-create-password-title">Set a password</h3><p>Create a secure initial password for the account.</p></div></div>
                <div class="staff-create-field-grid">
                    <label class="staff-create-field"><span>Password <b aria-hidden="true">*</b></span><input class="field" type="password" name="password" required minlength="12" autocomplete="new-password" placeholder="At least 12 characters"><small>@include('admin.overview._icon', ['name' => 'shield'])<span>Use at least 12 characters.</span></small></label>
                    <label class="staff-create-field"><span>Confirm password <b aria-hidden="true">*</b></span><input class="field" type="password" name="password_confirmation" required minlength="12" autocomplete="new-password" placeholder="Enter the password again"></label>
                </div>
            </section>
        </div>

        <div class="staff-create-footer"><span class="staff-create-footer-note">@include('admin.overview._icon', ['name' => 'shield'])<span>The account will need an assigned role to access protected Admin areas.</span></span><div><a class="btn" href="{{ route('admin.management-users.index') }}">Cancel</a><button class="btn btn-primary" type="submit">@include('admin.overview._icon', ['name' => 'plus'])<span>Create account</span></button></div></div>
    </form>
</div>
@endsection
