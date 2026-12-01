@extends('admin.layout')

@section('title', 'Create role')

@section('content')
<div class="page-heading role-page-heading"><div class="role-page-heading-copy"><span class="role-page-heading-icon">@include('admin.overview._icon', ['name' => 'badge'])</span><div><p class="eyebrow">ROLES &amp; ACCESS</p><h1>Create role</h1><p>Grant only permissions that you are authorized to assign.</p></div></div><a class="btn role-back-button" href="{{ route('admin.roles.index') }}">@include('admin.overview._icon', ['name' => 'arrow'])<span>Back to roles</span></a></div>
<form method="POST" action="{{ route('admin.roles.store') }}" class="panel role-form-panel">@csrf @include('admin.roles._form', ['submitLabel' => 'Create role'])</form>
@endsection
