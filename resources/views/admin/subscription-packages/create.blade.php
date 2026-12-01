@extends('admin.layout')
@section('title', 'Add Subscription Package')
@section('content')
<div class="page-heading package-page-heading"><div><div class="eyebrow">Subscription Packages</div><h1>Add Package</h1><p>Build a clear offer with pricing, duration, and availability.</p></div><span class="package-page-heading-mark">@include('admin.overview._icon', ['name' => 'card'])</span></div>
@include('admin.subscription-packages._form', ['action' => route('admin.subscription-packages.store'), 'submitLabel' => 'Create Package'])
@endsection
