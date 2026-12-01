@extends('admin.layout')
@section('title', 'Edit Player')
@section('content')
<div class="player-edit-page">
    <div class="page-heading player-edit-heading">
        <div>
            <div class="eyebrow">Players / Profile settings</div>
            <h1>Edit player profile</h1>
            <p>Update the player’s public profile, playing details and images.</p>
        </div>
        <div class="actions">
            @if($player->user && auth()->user()->can('users.update'))
                <a class="btn" href="{{ route('admin.users.edit', ['user' => $player->user, 'return_to' => route('admin.players.show', ['player' => $player, 'return_to' => request()->query('return_to')])]) }}">Edit account</a>
            @endif
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-red player-edit-errors" role="alert">
            <strong>Please review the highlighted information.</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form class="player-edit-form" method="POST" action="{{ route('admin.players.update', $player) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        <input type="hidden" name="return_to" value="{{ request()->query('return_to') }}">
        <input type="hidden" name="disciplines_present" value="1">

        <section class="player-edit-identity" aria-label="Player account">
            <div class="player-edit-avatar">
                @if($player->image)
                    <img src="{{ $player->image }}" alt="Current profile photo for {{ $player->full_name ?: $player->user?->name }}">
                @else
                    <span>{{ mb_substr($player->full_name ?: $player->user?->name ?: 'P', 0, 1) }}</span>
                @endif
            </div>
            <div class="player-edit-identity-copy">
                <span class="player-edit-kicker">Player account</span>
                <h2>{{ $player->full_name ?: $player->user?->name }}</h2>
                <p>{{ $player->user?->email ?: 'No linked email address' }}</p>
            </div>
            @if($player->playing_status)
                <span class="player-edit-status">{{ ucfirst($player->playing_status) }}</span>
            @endif
        </section>

        <section class="player-edit-section">
            <div class="player-edit-section-heading">
                <div><span class="player-edit-step">01</span><div><h2>Personal details</h2><p>Basic information shown on the player profile.</p></div></div>
            </div>
            <div class="player-edit-fields">
                <div class="form-field"><label for="full_name">Full name</label><input class="field" id="full_name" name="full_name" value="{{ old('full_name', $player->full_name) }}" autocomplete="name"></div>
                <div class="form-field"><label for="country_id">Country</label><select class="select" id="country_id" name="country_id"><option value="">No country</option>@foreach($countries as $country)<option value="{{ $country->id }}" @selected(old('country_id', $player->country_id) == $country->id)>{{ $country->flag_emoji ? $country->flag_emoji.' ' : '' }}{{ $country->name }}</option>@endforeach</select></div>
                <div class="form-field"><label for="city">City</label><input class="field" id="city" name="city" value="{{ old('city', $player->city) }}" autocomplete="address-level2"></div>
                <div class="form-field"><label for="birthdate">Birthdate</label><input class="field" id="birthdate" type="date" name="birthdate" value="{{ old('birthdate', $player->birthdate?->format('Y-m-d')) }}"></div>
                <div class="form-field"><label for="gender">Gender</label><select class="select" id="gender" name="gender"><option value="">Not set</option><option value="male" @selected(old('gender', $player->gender) === 'male')>Male</option><option value="female" @selected(old('gender', $player->gender) === 'female')>Female</option></select></div>
            </div>
        </section>

        <section class="player-edit-section">
            <div class="player-edit-section-heading">
                <div><span class="player-edit-step">02</span><div><h2>Playing profile</h2><p>Competition level, rankings and preferred disciplines.</p></div></div>
            </div>
            <div class="player-edit-fields">
                <div class="form-field"><label for="playing_status">Playing status</label><select class="select" id="playing_status" name="playing_status"><option value="">Not set</option>@foreach(['pro' => 'Pro', 'semi-pro' => 'Semi-pro', 'amateur' => 'Amateur'] as $value => $label)<option value="{{ $value }}" @selected(old('playing_status', $player->playing_status) === $value)>{{ $label }}</option>@endforeach</select></div>
                <div class="form-field"><label for="international_rank">International rank</label><input class="field" id="international_rank" type="number" min="0" name="international_rank" value="{{ old('international_rank', $player->international_rank) }}" inputmode="numeric"></div>
                <div class="form-field"><label for="cue_rank">CueBoard rank</label><input class="field" id="cue_rank" type="number" min="0" name="cue_rank" value="{{ old('cue_rank', $player->cue_rank) }}" inputmode="numeric"></div>
                <div class="form-field"><label for="billiards_ranking">Billiards rank</label><input class="field" id="billiards_ranking" type="number" min="0" name="billiards_ranking" value="{{ old('billiards_ranking', $player->billiards_ranking) }}" inputmode="numeric"></div>
                <fieldset class="player-edit-disciplines">
                    <legend>Disciplines</legend>
                    <p>Select every game the player competes in.</p>
                    <div class="player-discipline-options">
                        @foreach($disciplines as $discipline)
                            <label class="player-discipline-option"><input type="checkbox" name="disciplines[]" value="{{ $discipline['id'] }}" @checked(in_array($discipline['id'], old('disciplines', $player->disciplines ?? [])))><span>{{ $discipline['name'] }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
            </div>
        </section>

        <section class="player-edit-section">
            <div class="player-edit-section-heading">
                <div><span class="player-edit-step">03</span><div><h2>About the player</h2><p>A short biography and a personal quote.</p></div></div>
            </div>
            <div class="player-edit-fields player-edit-fields-single">
                <div class="form-field"><label for="bio">Biography</label><textarea class="field" id="bio" name="bio" rows="4">{{ old('bio', $player->bio) }}</textarea></div>
                <div class="form-field"><label for="quote">Quote</label><textarea class="field" id="quote" name="quote" rows="3">{{ old('quote', $player->quote) }}</textarea></div>
            </div>
        </section>

        <section class="player-edit-section">
            <div class="player-edit-section-heading">
                <div><span class="player-edit-step">04</span><div><h2>Social links</h2><p>Public links connected to the player profile.</p></div></div>
            </div>
            <div class="player-edit-fields">
                @foreach(['website' => 'Website', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube'] as $field => $label)
                    <div class="form-field"><label for="{{ $field }}">{{ $label }}</label><input class="field" id="{{ $field }}" type="url" name="{{ $field }}" value="{{ old($field, $player->$field) }}" placeholder="https://"></div>
                @endforeach
            </div>
        </section>

        <section class="player-edit-section">
            <div class="player-edit-section-heading">
                <div><span class="player-edit-step">05</span><div><h2>Profile imagery</h2><p>Upload a profile photo or cover. Leave a file empty to keep the current image.</p></div></div>
            </div>
            <div class="player-edit-fields player-edit-image-fields">
                <div class="form-field">
                    <label for="image">Profile image</label>
                    <div class="player-upload-control"><input id="image" type="file" name="image" accept="image/jpeg,image/png,image/webp" aria-describedby="image-help"><span id="image-help">JPG, PNG or WebP</span></div>
                    @if($player->image)<div class="player-current-image"><img src="{{ $player->image }}" alt="Current player profile image"><span>Current profile image</span></div>@endif
                </div>
                <div class="form-field">
                    <label for="cover">Cover image</label>
                    <div class="player-upload-control"><input id="cover" type="file" name="cover" accept="image/jpeg,image/png,image/webp" aria-describedby="cover-help"><span id="cover-help">JPG, PNG or WebP</span></div>
                    @if($player->cover)<div class="player-current-cover"><img src="{{ $player->cover }}" alt="Current player cover image"><span>Current cover image</span></div>@endif
                </div>
            </div>
        </section>

        <div class="player-edit-actions">
            <a class="btn" href="{{ \App\Support\AdminNavigation::backUrl(request()) }}">Cancel</a>
            <button class="btn btn-primary" type="submit">@include('admin.overview._icon', ['name' => 'check']) Save changes</button>
        </div>
    </form>
</div>
@endsection
