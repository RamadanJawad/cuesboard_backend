@extends('admin.layout')
@section('title', 'Edit Organizer Profile')
@section('content')
<div class="organizer-edit-page">
    <div class="page-heading organizer-edit-heading">
        <div>
            <div class="eyebrow">Organizers / Profile settings</div>
            <h1>Edit Organizer profile</h1>
            <p>Manage the Organizer’s public identity and recorded competition totals.</p>
        </div>
    </div>

    @if($errors->any())
        <div class="alert organizer-edit-errors" role="alert">
            <strong>Please review the highlighted information.</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form class="organizer-edit-form" method="POST" action="{{ route('admin.organizers.update', $organizer) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        <input type="hidden" name="return_to" value="{{ request()->query('return_to') }}">

        <section class="organizer-edit-identity" aria-label="Organizer account">
            <div class="organizer-edit-logo">
                @if($organizer->logo)
                    <img src="{{ $organizer->logo }}" alt="{{ $organizer->name }} logo">
                @else
                    <span>{{ mb_substr($organizer->name ?: 'O', 0, 1) }}</span>
                @endif
            </div>
            <div class="organizer-edit-identity-copy">
                <span class="organizer-edit-kicker">Organizer profile</span>
                <h2>{{ $organizer->name }}</h2>
                <p>{{ $organizer->user?->email ?? 'No linked account' }}</p>
            </div>
            <span class="organizer-edit-account-badge">{{ $organizer->user ? 'Linked account' : 'No linked account' }}</span>
        </section>

        <section class="organizer-edit-section">
            <div class="organizer-edit-section-heading">
                <div><span class="organizer-edit-step">01</span><div><h2>Organization details</h2><p>Public contact and location information.</p></div></div>
            </div>
            <div class="organizer-edit-fields">
                <div class="form-field"><label for="name">Organizer name <span>Required</span></label><input class="field" id="name" name="name" maxlength="255" required value="{{ old('name', $organizer->name) }}" autocomplete="organization"></div>
                <div class="form-field"><label for="email">Contact email <span>Required</span></label><input class="field" id="email" name="email" type="email" maxlength="255" required value="{{ old('email', $organizer->email) }}" autocomplete="email"></div>
                <div class="form-field"><label for="phone">Phone <span>Required</span></label><input class="field" id="phone" name="phone" maxlength="255" required value="{{ old('phone', $organizer->phone) }}" autocomplete="tel"></div>
                <div class="form-field"><label for="country_id">Country <span>Required</span></label><select class="select" id="country_id" name="country_id" required><option value="">Choose a country</option>@foreach($countries as $country)<option value="{{ $country->id }}" @selected((string) old('country_id', $organizer->country_id) === (string) $country->id)>{{ $country->flag_emoji ? $country->flag_emoji.' ' : '' }}{{ $country->name }}</option>@endforeach</select></div>
                <div class="form-field"><label for="established_at">Established year <span>Required</span></label><input class="field" id="established_at" name="established_at" type="number" min="1901" max="{{ now()->year }}" required value="{{ old('established_at', $organizer->established_at) }}" inputmode="numeric"></div>
            </div>
        </section>

        <section class="organizer-edit-section">
            <div class="organizer-edit-section-heading">
                <div><span class="organizer-edit-step">02</span><div><h2>Competition totals</h2><p>Recorded Organizer totals maintained by the Admin.</p></div></div>
            </div>
            <div class="organizer-edit-fields organizer-edit-totals">
                <div class="form-field organizer-edit-total-field"><label for="tournaments">Tournaments</label><input class="field" id="tournaments" name="tournaments" type="number" min="0" required value="{{ old('tournaments', $organizer->tournaments) }}" inputmode="numeric"><small>Total tournaments associated with this Organizer.</small></div>
                <div class="form-field organizer-edit-total-field"><label for="leagues">Leagues</label><input class="field" id="leagues" name="leagues" type="number" min="0" required value="{{ old('leagues', $organizer->leagues) }}" inputmode="numeric"><small>Total leagues associated with this Organizer.</small></div>
            </div>
        </section>

        <section class="organizer-edit-section">
            <div class="organizer-edit-section-heading">
                <div><span class="organizer-edit-step">03</span><div><h2>Branding</h2><p>Keep the current logo or upload a replacement.</p></div></div>
            </div>
            <div class="organizer-edit-fields organizer-edit-branding-fields">
                <div class="form-field organizer-edit-logo-field">
                    <label for="logo">Organizer logo</label>
                    <div class="organizer-upload-control"><input id="logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="organizer-logo-help"><span id="organizer-logo-help">JPG, PNG or WebP · Maximum 5 MB</span></div>
                    @if($organizer->logo)<small class="organizer-current-logo-note">A logo is currently set. Selecting a file will replace it.</small>@endif
                </div>
                <div class="organizer-brand-note"><span class="organizer-brand-mark">CA</span><div><strong>Organizer identity</strong><p>The logo appears alongside this Organizer’s public profile and competitions.</p></div></div>
            </div>
        </section>

        <div class="organizer-edit-actions">
            <a class="btn" href="{{ \App\Support\AdminNavigation::backUrl(request()) }}">Cancel</a>
            <button class="btn btn-primary" type="submit">@include('admin.overview._icon', ['name' => 'check']) Save Organizer profile</button>
        </div>
    </form>
</div>
@endsection
