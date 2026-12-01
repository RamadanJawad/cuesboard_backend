@php($package = $package ?? null)
@php($scoreAfterCompletion = old('is_set_score_after_match_completed', $package?->is_set_score_after_match_completed))
<form class="package-form" method="POST" action="{{ $action }}">
    @csrf<input type="hidden" name="return_to" value="{{ request()->input('return_to') }}"> @if(($method ?? 'POST') !== 'POST') @method($method) @endif

    <div class="panel package-form-intro">
        <div class="panel-header package-form-header"><span class="package-header-icon">@include('admin.overview._icon', ['name' => 'card'])</span><div><h2>{{ $package ? 'Package details' : 'Package setup' }}</h2><span class="secondary">Configure the offer, price and access period shown to members.</span></div><span class="package-currency-pill">USD · $</span></div>
    </div>

    <section class="panel package-form-card" aria-labelledby="package-basic-heading">
        <header class="package-form-section"><span class="package-section-icon">@include('admin.overview._icon', ['name' => 'document'])</span><div><h3 id="package-basic-heading">Basic information</h3><p>Set the package name and optional description.</p></div></header>
        <div class="package-form-section-body">
            <div class="form-grid package-basic-grid">
                <div class="form-field"><label for="name">Package name <span class="required-mark">*</span></label><input class="field" id="name" name="name" maxlength="255" required value="{{ old('name', $package?->name) }}" placeholder="e.g. Individual Trial">@error('name')<span class="error-text">{{ $message }}</span>@enderror</div>
                <div class="form-field full"><label for="description">Public description</label><textarea class="field" id="description" name="description" rows="4" maxlength="65535" placeholder="Customer-facing description shown for active packages">{{ old('description', $package?->description) }}</textarea><span class="field-hint">Active packages are listed publicly, so use customer-facing text only.</span>@error('description')<span class="error-text">{{ $message }}</span>@enderror</div>
            </div>
        </div>
    </section>

    <section class="panel package-form-card" aria-labelledby="package-pricing-heading">
        <header class="package-form-section"><span class="package-section-icon">@include('admin.overview._icon', ['name' => 'card'])</span><div><h3 id="package-pricing-heading">Classification and pricing</h3><p>Choose a subscription group and set its USD price.</p></div></header>
        <div class="package-form-section-body">
            <div class="form-grid">
                <div class="form-field"><label for="group_key">Subscription group <span class="required-mark">*</span></label><select class="select" id="group_key" name="group_key" required><option value="">Choose a group</option>@foreach($groups as $key => $label)<option value="{{ $key }}" @selected(old('group_key', $package?->group_key) === $key)>{{ $label }}</option>@endforeach</select>@error('group_key')<span class="error-text">{{ $message }}</span>@enderror</div>
                <div class="form-field"><label for="price">Price <span class="required-mark">*</span></label><div class="money-input"><span aria-hidden="true">$</span><input class="field" id="price" name="price" type="number" min="0" max="9999999999.99" step="0.01" inputmode="decimal" required value="{{ old('price', $package?->price ?? '0.00') }}" placeholder="0.00"><span class="money-currency">USD</span></div><span class="field-hint">Up to two decimal places.</span>@error('price')<span class="error-text">{{ $message }}</span>@enderror</div>
            </div>
        </div>
    </section>

    <section class="panel package-form-card" aria-labelledby="package-duration-heading">
        <header class="package-form-section"><span class="package-section-icon">@include('admin.overview._icon', ['name' => 'clock'])</span><div><h3 id="package-duration-heading">Duration</h3><p>Set how long a subscription lasts after activation.</p></div></header>
        <div class="package-form-section-body">
            <div class="form-grid">
                <div class="form-field"><label for="duration_value">Duration value <span class="required-mark">*</span></label><input class="field" id="duration_value" name="duration_value" type="number" min="1" step="1" max="4294967295" required value="{{ old('duration_value', $package?->duration_value ?? 1) }}">@error('duration_value')<span class="error-text">{{ $message }}</span>@enderror</div>
                <div class="form-field"><label for="duration_unit">Duration unit <span class="required-mark">*</span></label><select class="select" id="duration_unit" name="duration_unit" required>@foreach($durationUnits as $key => $label)<option value="{{ $key }}" @selected(old('duration_unit', $package?->duration_unit ?? 'months') === $key)>{{ $label }}</option>@endforeach</select>@error('duration_unit')<span class="error-text">{{ $message }}</span>@enderror</div>
            </div>
        </div>
    </section>

    <section class="panel package-form-card" aria-labelledby="package-limits-heading">
        <header class="package-form-section"><span class="package-section-icon">@include('admin.overview._icon', ['name' => 'users'])</span><div><h3 id="package-limits-heading">Package limits</h3><p>Set the competition and per-competition player allowances.</p></div></header>
        <div class="package-form-section-body">
            <div class="form-grid">
                <div class="form-field"><label for="number_of_competitions">Number of Competitions @if(!$package || $package->number_of_competitions !== null)<span class="required-mark">*</span>@endif</label><input class="field" id="number_of_competitions" name="number_of_competitions" type="number" min="1" max="4294967295" step="1" @required(!$package || $package->number_of_competitions !== null) value="{{ old('number_of_competitions', $package?->number_of_competitions) }}"><span class="field-hint">Maximum total number of tournaments and leagues allowed by this package.</span>@error('number_of_competitions')<span class="error-text">{{ $message }}</span>@enderror</div>
                <div class="form-field"><label for="max_players_per_competition">Maximum Players per Competition @if(!$package || $package->max_players_per_competition !== null)<span class="required-mark">*</span>@endif</label><select class="select" id="max_players_per_competition" name="max_players_per_competition" @required(!$package || $package->max_players_per_competition !== null)><option value="">{{ $package && $package->max_players_per_competition === null ? 'Not configured' : 'Choose a limit' }}</option>@foreach($playerLimitOptions as $playerLimit)<option value="{{ $playerLimit }}" @selected((string) old('max_players_per_competition', $package?->max_players_per_competition) === (string) $playerLimit)>{{ number_format($playerLimit) }}</option>@endforeach</select><span class="field-hint">Maximum number of players allowed in each tournament or league.</span>@error('max_players_per_competition')<span class="error-text">{{ $message }}</span>@enderror</div>
            </div>
        </div>
    </section>

    <section class="panel package-form-card" aria-labelledby="package-scoreboard-heading">
        <header class="package-form-section"><span class="package-section-icon">@include('admin.overview._icon', ['name' => 'badge'])</span><div><h3 id="package-scoreboard-heading">Scoreboard access</h3><p>Configure scoreboard device access and completed-match score changes.</p></div></header>
        <div class="package-form-section-body">
            <div class="form-grid">
                <div class="form-field"><input type="hidden" name="allow_multiple_scoreboard_devices" value="0"><label class="checkbox-field" for="allow_multiple_scoreboard_devices"><input id="allow_multiple_scoreboard_devices" type="checkbox" name="allow_multiple_scoreboard_devices" value="1" @checked(old('allow_multiple_scoreboard_devices', $package?->allow_multiple_scoreboard_devices ?? false))><span><strong>Allow Multiple Scoreboard Devices</strong><small>ربط أكثر من جهاز</small></span></label>@error('allow_multiple_scoreboard_devices')<span class="error-text">{{ $message }}</span>@enderror</div>
                <div class="form-field"><input type="hidden" name="is_set_score_after_match_completed" value="0"><label class="checkbox-field" for="is_set_score_after_match_completed"><input id="is_set_score_after_match_completed" type="checkbox" name="is_set_score_after_match_completed" value="1" @checked(old('is_set_score_after_match_completed', $package?->is_set_score_after_match_completed ?? false))><span><strong>Allow Setting Score After Match Completion</strong><small lang="ar" dir="rtl">يُسمح للمنظّم بتحديث النتيجة بعد انتهاء المباراة.</small></span></label>@error('is_set_score_after_match_completed')<span class="error-text">{{ $message }}</span>@enderror</div>
            </div>
        </div>
    </section>

    <section class="panel package-form-card" aria-labelledby="package-bracket-heading">
        <header class="package-form-section"><span class="package-section-icon">@include('admin.overview._icon', ['name' => 'trophy'])</span><div><h3 id="package-bracket-heading">Bracket access</h3><p>Configure whether Organizers can set custom Tournament bracket seeds.</p></div></header>
        <div class="package-form-section-body">
            <div class="form-grid">
                <div class="form-field"><input type="hidden" name="allow_use_customize_bracket_seed" value="0"><label class="checkbox-field" for="allow_use_customize_bracket_seed"><input id="allow_use_customize_bracket_seed" type="checkbox" name="allow_use_customize_bracket_seed" value="1" @checked(old('allow_use_customize_bracket_seed', $package?->allow_use_customize_bracket_seed ?? false))><span><strong>Allow Custom Bracket Seeding</strong><small>Allow the Organizer to assign players to Tournament bracket positions.</small></span></label>@error('allow_use_customize_bracket_seed')<span class="error-text">{{ $message }}</span>@enderror</div>
            </div>
        </div>
    </section>

    <section class="panel package-form-card" aria-labelledby="package-availability-heading">
        <header class="package-form-section"><span class="package-section-icon">@include('admin.overview._icon', ['name' => 'shield'])</span><div><h3 id="package-availability-heading">Availability and display</h3><p>Choose trial and active states, then set this package’s order in the catalog.</p></div></header>
        <div class="package-form-section-body">
            <div class="form-grid package-options">
                <div class="form-field"><input type="hidden" name="is_trial" value="0"><label class="checkbox-field" for="is_trial"><input id="is_trial" type="checkbox" name="is_trial" value="1" @checked(old('is_trial', $package?->is_trial ?? false))><span><strong>Trial package</strong><small>Mark this package as a trial.</small></span></label>@error('is_trial')<span class="error-text">{{ $message }}</span>@enderror</div>
                <div class="form-field"><input type="hidden" name="is_active" value="0"><label class="checkbox-field" for="is_active"><input id="is_active" type="checkbox" name="is_active" value="1" @checked(old('is_active', $package?->is_active ?? true))><span><strong>Active</strong><small>Listed on the public packages page.</small></span></label>@error('is_active')<span class="error-text">{{ $message }}</span>@enderror</div>
                <div class="form-field"><label for="sort_order">Sort order</label><input class="field" id="sort_order" name="sort_order" type="number" min="0" max="4294967295" step="1" required value="{{ old('sort_order', $package?->sort_order ?? 0) }}"><span class="field-hint">Lower values appear first within a group.</span>@error('sort_order')<span class="error-text">{{ $message }}</span>@enderror</div>
            </div>
        </div>
    </section>

    <div class="panel package-form-actions">
        <div class="package-form-footer"><span class="package-footer-note">Changes take effect for future package offers.</span><div><a class="btn" href="{{ \App\Support\AdminNavigation::backUrl(request()) }}">Cancel</a><button class="btn btn-primary" type="submit">@include('admin.overview._icon', ['name' => 'check']) {{ $submitLabel }}</button></div></div>
    </div>
</form>
