@extends('admin.layout')
@section('title', 'Edit User Account')
@section('content')
<div class="page-heading">
    <div><div class="eyebrow">Users management / Account</div><h1>Edit user account</h1><p>Change the user's account name and email. Access and role controls are managed separately.</p></div>
    
</div>
<form class="panel admin-edit-form" method="POST" action="{{ route('admin.users.update', $user) }}">
    @csrf @method('PUT')<input type="hidden" name="return_to" value="{{ request()->query('return_to') }}">
    <div class="panel-header"><h2>{{ $user->name }}</h2><span class="badge">{{ ucfirst($user->type) }} account</span></div>
    <div class="panel-body"><div class="form-grid">
        <div class="form-field"><label for="name">Account name</label><input class="field" id="name" name="name" maxlength="255" required value="{{ old('name', $user->name) }}"></div>
        <div class="form-field"><label for="email">Account email</label><input class="field" id="email" name="email" type="email" maxlength="255" required value="{{ old('email', $user->email) }}"><span class="secondary">Changing the email requires the user to verify the new address and revokes existing API tokens.</span></div>
    </div></div>
    <div class="panel-header" style="justify-content:flex-end"><a class="btn" href="{{ \App\Support\AdminNavigation::backUrl(request()) }}">Cancel</a><button class="btn btn-primary" type="submit">@include('admin.overview._icon', ['name' => 'check']) Save account</button></div>
</form>
@endsection
