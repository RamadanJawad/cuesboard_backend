@extends('admin.layout')

@section('title', 'Edit '.$role->name)

@section('content')
<div class="page-heading role-page-heading"><div class="role-page-heading-copy"><span class="role-page-heading-icon">@include('admin.overview._icon', ['name' => 'badge'])</span><div><p class="eyebrow">ROLES &amp; ACCESS</p><h1>{{ $role->name }}</h1><p>Update this custom role’s description and permitted actions.</p></div></div><a class="btn role-back-button" href="{{ route('admin.roles.index') }}">@include('admin.overview._icon', ['name' => 'arrow'])<span>Back to roles</span></a></div>
<form method="POST" action="{{ route('admin.roles.update', $role) }}" class="panel role-form-panel">@csrf @method('PUT') @include('admin.roles._form', ['submitLabel' => 'Save role', 'selectedPermissions' => $role->permissions->pluck('key')->all()])</form>
@endsection
