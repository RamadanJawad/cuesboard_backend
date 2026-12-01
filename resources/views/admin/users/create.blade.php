@extends('admin.layout')
@section('title', 'Create User')
@section('content')
<div class="user-create-page">
<div class="page-heading user-create-heading">
    <div class="user-create-heading-copy">
        <div class="eyebrow">Users management</div>
        <h1>Create account</h1>
        <p>Create a User account on its own, or link a Player or Organizer profile to the same login.</p>
    </div>
    <div class="user-create-profile-flow" role="group" aria-label="Account and profile setup" aria-live="polite">
        <div class="user-create-flow-node">
            <span class="user-create-flow-icon">@include('admin.overview._icon', ['name' => 'users'])</span>
            <span class="user-create-flow-copy"><small>Login account</small><strong>User</strong></span>
        </div>
        <span class="user-create-flow-connector" id="user-create-profile-connector" aria-hidden="true">@include('admin.overview._icon', ['name' => 'arrow'])</span>
        <div class="user-create-flow-node user-create-flow-target">
            <span class="user-create-flow-icon">
                <span data-profile-icon="user" @if(old('profile_type', $profileType) !== 'user') hidden @endif>@include('admin.overview._icon', ['name' => 'layers'])</span>
                <span data-profile-icon="player" @if(old('profile_type', $profileType) !== 'player') hidden @endif>@include('admin.overview._icon', ['name' => 'medal'])</span>
                <span data-profile-icon="organizer" @if(old('profile_type', $profileType) !== 'organizer') hidden @endif>@include('admin.overview._icon', ['name' => 'building'])</span>
            </span>
            <span class="user-create-flow-copy"><small>Linked profile</small><strong id="user-create-profile-name">{{ old('profile_type', $profileType) === 'player' ? 'Player profile' : (old('profile_type', $profileType) === 'organizer' ? 'Organizer profile' : 'No linked profile') }}</strong></span>
        </div>
    </div>
</div>

@if($errors->any())
    <div class="panel user-create-errors" role="alert">
        <span class="user-create-error-icon">@include('admin.overview._icon', ['name' => 'shield-off'])</span>
        <div><strong>Please correct the highlighted information.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    </div>
@endif

<form id="user-create-form" class="admin-edit-form user-create-form" method="POST" action="{{ route('admin.users.store') }}" enctype="multipart/form-data">
    @csrf<input type="hidden" name="return_to" value="{{ request()->query('return_to') }}">
    <section class="panel user-create-section user-create-account-section" aria-labelledby="user-create-account-title">
    <div class="panel-header user-create-section-header">
        <div class="user-create-section-title">
            <span class="user-create-section-icon">@include('admin.overview._icon', ['name' => 'users'])</span>
            <span><h2 id="user-create-account-title">Account details</h2><p>Login credentials and profile type</p></span>
        </div>
        <span class="badge user-create-account-badge">Saved account type: User</span>
    </div>
    <div class="panel-body">
        <div class="form-grid">
            <div class="form-field"><label for="profile_type">Create account with</label><select class="select" id="profile_type" name="profile_type" required><option value="user" @selected(old('profile_type', $profileType) === 'user')>User account only</option><option value="player" @selected(old('profile_type', $profileType) === 'player')>Player account and profile</option><option value="organizer" @selected(old('profile_type', $profileType) === 'organizer')>Organizer account and profile</option></select><span class="secondary">Player and Organizer are linked profiles; the saved User type remains “user”.</span></div>
            <div class="form-field"><label for="name">Account name</label><input class="field" id="name" name="name" maxlength="255" required value="{{ old('name') }}"></div>
            <div class="form-field"><label for="email">Login email</label><input class="field" id="email" type="email" name="email" maxlength="255" required value="{{ old('email') }}"></div>
            <div class="form-field"><label for="password">Initial password</label><input class="field" id="password" type="password" name="password" minlength="8" required autocomplete="new-password"></div>
            <div class="form-field"><label for="password_confirmation">Confirm password</label><input class="field" id="password_confirmation" type="password" name="password_confirmation" minlength="8" required autocomplete="new-password"></div>
            <div class="form-field full user-create-verification">
                <label><input type="checkbox" name="email_verified" value="1" @checked(old('email_verified'))><span class="user-create-verification-icon">@include('admin.overview._icon', ['name' => 'shield'])</span><span>Mark the login email as verified</span></label>
                <span class="secondary">Only select this after confirming ownership. Otherwise the account must complete email verification before login.</span>
            </div>
        </div>
    </div>
    </section>

    <fieldset id="player-fields" class="panel user-create-section user-create-profile-section" aria-labelledby="user-create-player-title">
        <div class="panel-header user-create-section-header">
            <div class="user-create-section-title">
                <span class="user-create-section-icon">@include('admin.overview._icon', ['name' => 'medal'])</span>
                <span><h2 id="user-create-player-title">Player profile</h2><p>Competition identity and player details</p></span>
            </div>
            <span class="user-create-section-note">Profile details can also be completed later.</span>
        </div>
        <div class="panel-body"><div class="form-grid">
            <div class="form-field"><label for="player_full_name">Player name</label><input class="field" id="player_full_name" name="player[full_name]" maxlength="255" value="{{ old('player.full_name') }}"></div>
            <div class="form-field"><label for="player_country_id">Country</label><select class="select" id="player_country_id" name="player[country_id]"><option value="">No country</option>@foreach($countries as $country)<option value="{{ $country->id }}" @selected(old('player.country_id') == $country->id)>{{ $country->flag_emoji ? $country->flag_emoji.' ' : '' }}{{ $country->name }}</option>@endforeach</select></div>
            <div class="form-field"><label for="player_city">City</label><input class="field" id="player_city" name="player[city]" maxlength="255" value="{{ old('player.city') }}"></div>
            <div class="form-field"><label for="player_playing_status">Playing status</label><select class="select" id="player_playing_status" name="player[playing_status]"><option value="">Not set</option>@foreach(['pro'=>'Pro','semi-pro'=>'Semi-pro','amateur'=>'Amateur'] as $value=>$label)<option value="{{ $value }}" @selected(old('player.playing_status') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="form-field"><label for="player_birthdate">Birthdate</label><input class="field" id="player_birthdate" type="date" name="player[birthdate]" value="{{ old('player.birthdate') }}"></div>
            <div class="form-field"><label for="player_gender">Gender</label><select class="select" id="player_gender" name="player[gender]"><option value="">Not set</option><option value="male" @selected(old('player.gender') === 'male')>Male</option><option value="female" @selected(old('player.gender') === 'female')>Female</option></select></div>
            <div class="form-field"><label for="player_international_rank">International rank</label><input class="field" id="player_international_rank" type="number" min="0" name="player[international_rank]" value="{{ old('player.international_rank', 0) }}"></div>
            <div class="form-field"><label for="player_cue_rank">CueBoard rank</label><input class="field" id="player_cue_rank" type="number" min="0" name="player[cue_rank]" value="{{ old('player.cue_rank', 0) }}"></div>
            <div class="form-field"><label for="player_billiards_ranking">Billiards rank</label><input class="field" id="player_billiards_ranking" type="number" min="0" name="player[billiards_ranking]" value="{{ old('player.billiards_ranking', 0) }}"></div>
            <div class="form-field full"><label>Disciplines</label><div style="display:flex;flex-wrap:wrap;gap:10px">@foreach($disciplines as $discipline)<label style="display:flex;align-items:center;gap:6px;font-size:12px;font-weight:400"><input type="checkbox" name="player[disciplines][]" value="{{ $discipline['id'] }}" @checked(in_array($discipline['id'], old('player.disciplines', [])))>{{ $discipline['name'] }}</label>@endforeach</div></div>
            <div class="form-field full"><label for="player_bio">Biography</label><textarea class="field" id="player_bio" name="player[bio]">{{ old('player.bio') }}</textarea></div>
            <div class="form-field full"><label for="player_quote">Quote</label><textarea class="field" id="player_quote" name="player[quote]">{{ old('player.quote') }}</textarea></div>
            @foreach(['website'=>'Website','facebook'=>'Facebook','instagram'=>'Instagram','youtube'=>'YouTube'] as $field=>$label)<div class="form-field"><label for="player_{{ $field }}">{{ $label }}</label><input class="field" id="player_{{ $field }}" type="url" name="player[{{ $field }}]" value="{{ old('player.'.$field) }}"></div>@endforeach
            <div class="form-field"><label for="player_image">Profile image</label><input class="field" id="player_image" type="file" name="player[image]" accept="image/jpeg,image/png,image/webp"><span class="secondary">JPG, PNG, or WebP; maximum 5 MB.</span></div>
            <div class="form-field"><label for="player_cover">Cover image</label><input class="field" id="player_cover" type="file" name="player[cover]" accept="image/jpeg,image/png,image/webp"><span class="secondary">JPG, PNG, or WebP; maximum 5 MB.</span></div>
        </div></div>
    </fieldset>

    <fieldset id="organizer-fields" class="panel user-create-section user-create-profile-section" aria-labelledby="user-create-organizer-title">
        <div class="panel-header user-create-section-header">
            <div class="user-create-section-title">
                <span class="user-create-section-icon">@include('admin.overview._icon', ['name' => 'building'])</span>
                <span><h2 id="user-create-organizer-title">Organizer profile</h2><p>Organization identity and contact details</p></span>
            </div>
            <span class="user-create-section-note">A logo and required profile details are needed to create this profile.</span>
        </div>
        <div class="panel-body"><div class="form-grid">
            <div class="form-field"><label for="organizer_name">Organizer name</label><input class="field" id="organizer_name" name="organizer[name]" maxlength="255" value="{{ old('organizer.name') }}"></div>
            <div class="form-field"><label for="organizer_email">Contact email</label><input class="field" id="organizer_email" type="email" name="organizer[email]" maxlength="255" value="{{ old('organizer.email') }}"></div>
            <div class="form-field"><label for="organizer_phone">Phone</label><input class="field" id="organizer_phone" name="organizer[phone]" maxlength="255" value="{{ old('organizer.phone') }}"></div>
            <div class="form-field"><label for="organizer_country_id">Country</label><select class="select" id="organizer_country_id" name="organizer[country_id]"><option value="">Choose a country</option>@foreach($countries as $country)<option value="{{ $country->id }}" @selected(old('organizer.country_id') == $country->id)>{{ $country->flag_emoji ? $country->flag_emoji.' ' : '' }}{{ $country->name }}</option>@endforeach</select></div>
            <div class="form-field"><label for="organizer_established_at">Established year</label><input class="field" id="organizer_established_at" name="organizer[established_at]" type="number" min="1901" max="{{ now()->year }}" value="{{ old('organizer.established_at') }}"></div>
            <div class="form-field"><label for="organizer_tournaments">Tournament total</label><input class="field" id="organizer_tournaments" name="organizer[tournaments]" type="number" min="0" value="{{ old('organizer.tournaments', 0) }}"></div>
            <div class="form-field"><label for="organizer_leagues">League total</label><input class="field" id="organizer_leagues" name="organizer[leagues]" type="number" min="0" value="{{ old('organizer.leagues', 0) }}"></div>
            <div class="form-field"><label for="organizer_logo">Organizer logo</label><input class="field" id="organizer_logo" name="organizer[logo]" type="file" accept="image/jpeg,image/png,image/webp"><span class="secondary">JPG, PNG, or WebP; maximum 5 MB.</span></div>
        </div></div>
    </fieldset>

    <div class="user-create-actions"><a class="btn" href="{{ \App\Support\AdminNavigation::backUrl(request()) }}">Cancel</a><button class="btn btn-primary" type="submit">@include('admin.overview._icon', ['name' => 'check']) Create account</button></div>
</form>
</div>
<script>
    (() => {
        const select = document.getElementById('profile_type');
        const player = document.getElementById('player-fields');
        const organizer = document.getElementById('organizer-fields');
        const profileName = document.getElementById('user-create-profile-name');
        const profileConnector = document.getElementById('user-create-profile-connector');
        const profileIcons = document.querySelectorAll('[data-profile-icon]');
        const profileLabels = { user: 'No linked profile', player: 'Player profile', organizer: 'Organizer profile' };
        const sync = () => {
            player.hidden = select.value !== 'player';
            organizer.hidden = select.value !== 'organizer';
            player.disabled = select.value !== 'player';
            organizer.disabled = select.value !== 'organizer';
            profileName.textContent = profileLabels[select.value] || profileLabels.user;
            profileConnector.hidden = select.value === 'user';
            profileIcons.forEach((icon) => { icon.hidden = icon.dataset.profileIcon !== select.value; });
            organizer.querySelectorAll('[name="organizer[name]"], [name="organizer[email]"], [name="organizer[phone]"], [name="organizer[country_id]"], [name="organizer[established_at]"], [name="organizer[logo]"]').forEach((field) => field.required = select.value === 'organizer');
        };
        select.addEventListener('change', sync);
        sync();
    })();
</script>
@endsection
