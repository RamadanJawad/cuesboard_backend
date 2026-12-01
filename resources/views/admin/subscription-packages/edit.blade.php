@extends('admin.layout')
@section('title', 'Edit Subscription Package')
@section('content')
<div class="page-heading package-page-heading"><div><div class="eyebrow">Subscription Packages</div><h1>Edit Package</h1><p>Update the offer while keeping its catalog details consistent.</p></div><span class="package-page-heading-mark">@include('admin.overview._icon', ['name' => 'card'])</span></div>
@include('admin.subscription-packages._form', ['package' => $package, 'action' => route('admin.subscription-packages.update', $package), 'method' => 'PUT', 'submitLabel' => 'Save Changes'])
@endsection
