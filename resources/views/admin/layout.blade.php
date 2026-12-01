<!doctype html>
<html lang="{{ str_starts_with(app()->getLocale(), 'ar') ? 'ar' : 'en' }}" dir="{{ str_starts_with(app()->getLocale(), 'ar') ? 'rtl' : 'ltr' }}" data-theme="light">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Admin') · CueBoard</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
    @if(request()->routeIs('admin.package-requests.index'))
        <link rel="stylesheet" href="{{ asset('css/admin-package-requests.css') }}?v={{ filemtime(public_path('css/admin-package-requests.css')) }}">
    @endif
    @if(request()->routeIs('admin.package-requests.show'))
        <link rel="stylesheet" href="{{ asset('css/admin-package-request-detail.css') }}?v={{ filemtime(public_path('css/admin-package-request-detail.css')) }}">
    @endif
    @if(request()->routeIs('admin.players.show'))
        <link rel="stylesheet" href="{{ asset('css/admin-player-profile.css') }}?v={{ filemtime(public_path('css/admin-player-profile.css')) }}">
    @endif
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar">
        <a href="{{ \App\Support\AdminNavigation::landingUrl(auth()->user()) }}" class="brand" style="color:inherit;text-decoration:none">
            <span class="brand-mark">CB</span><span><span class="brand-name">CueBoard</span><span class="brand-caption">Platform administration</span></span>
        </a>
        <div class="sidebar-navigation">
            <section class="sidebar-nav-section" aria-label="Workspace">
                <p class="nav-label">Workspace</p>
                <nav class="admin-nav">
                    @can('dashboard.view')<a href="{{ route('admin.overview') }}" class="{{ request()->routeIs('admin.overview') ? 'active' : '' }}" @if(request()->routeIs('admin.overview')) aria-current="page" @endif><span class="nav-indicator"></span><span class="nav-icon">@include('admin.overview._icon', ['name' => 'dashboard'])</span><span>Overview</span></a>@endcan
                </nav>
            </section>
            @if(auth()->user()->can('users.view') || auth()->user()->can('players.view') || auth()->user()->can('organizers.view'))<section class="sidebar-nav-section" aria-label="People">
                <p class="nav-label">People</p>
                <nav class="admin-nav">
                    @can('users.view')<a href="{{ route('admin.users.index') }}" class="{{ request()->routeIs('admin.users.*') ? 'active' : '' }}" @if(request()->routeIs('admin.users.*')) aria-current="page" @endif><span class="nav-indicator"></span><span class="nav-icon">@include('admin.overview._icon', ['name' => 'users'])</span><span>All users</span></a>@endcan
                    @can('players.view')<a href="{{ route('admin.players.index') }}" class="{{ request()->routeIs('admin.players.*') ? 'active' : '' }}" @if(request()->routeIs('admin.players.*')) aria-current="page" @endif><span class="nav-indicator"></span><span class="nav-icon">@include('admin.overview._icon', ['name' => 'player'])</span><span>Players</span></a>@endcan
                    @can('organizers.view')<a href="{{ route('admin.organizers.index') }}" class="{{ request()->routeIs('admin.organizers.*') ? 'active' : '' }}" @if(request()->routeIs('admin.organizers.*')) aria-current="page" @endif><span class="nav-indicator"></span><span class="nav-icon">@include('admin.overview._icon', ['name' => 'building'])</span><span>Organizers</span></a>@endcan
                </nav>
            </section>@endif
            @if(auth()->user()->can('competitions.view') || auth()->user()->can('subscription_packages.view') || auth()->user()->can('package_requests.view') || auth()->user()->can('content.view') || auth()->user()->can('roles.view'))<section class="sidebar-nav-section" aria-label="Platform">
                <p class="nav-label">Platform</p>
                <nav class="admin-nav">
                    @can('competitions.view')<a href="{{ route('admin.competitions.index') }}" class="{{ request()->routeIs('admin.competitions.*') ? 'active' : '' }}" @if(request()->routeIs('admin.competitions.*')) aria-current="page" @endif><span class="nav-indicator"></span><span class="nav-icon">@include('admin.overview._icon', ['name' => 'trophy'])</span><span>Competitions</span></a>@endcan
                    @can('subscription_packages.view')<a href="{{ route('admin.subscription-packages.index') }}" class="{{ request()->routeIs('admin.subscription-packages.*') ? 'active' : '' }}" @if(request()->routeIs('admin.subscription-packages.*')) aria-current="page" @endif><span class="nav-indicator"></span><span class="nav-icon">@include('admin.overview._icon', ['name' => 'card'])</span><span>Subscription packages</span></a>@endcan
                    @can('package_requests.view')
                    @php($unreadRequests = \App\Models\PackageRequest::query()->where('status', 'pending')->whereNull('read_at')->count())
                    <a href="{{ route('admin.package-requests.index') }}" class="{{ request()->routeIs('admin.package-requests.*') ? 'active' : '' }}" @if(request()->routeIs('admin.package-requests.*')) aria-current="page" @endif><span class="nav-indicator"></span><span class="nav-icon">@include('admin.overview._icon', ['name' => 'card'])</span><span>Package Requests</span>@if($unreadRequests)<span class="badge">{{ $unreadRequests }}</span>@endif</a>
                    @endcan
                    @can('content.view')<a href="{{ route('admin.content.index') }}" class="{{ request()->routeIs('admin.content.*', 'admin.articles.*', 'admin.categories.*') ? 'active' : '' }}" @if(request()->routeIs('admin.content.*', 'admin.articles.*', 'admin.categories.*')) aria-current="page" @endif><span class="nav-indicator"></span><span class="nav-icon">@include('admin.overview._icon', ['name' => 'document'])</span><span>Content management</span></a>@endcan
                    @can('roles.view')<a href="{{ route('admin.roles.index') }}" class="{{ request()->routeIs('admin.roles.*') ? 'active' : '' }}" @if(request()->routeIs('admin.roles.*')) aria-current="page" @endif><span class="nav-indicator"></span><span class="nav-icon">@include('admin.overview._icon', ['name' => 'users'])</span><span>Roles & access</span></a>@endcan
                    @if(auth()->user()->type === 'admin')<a href="{{ route('admin.management-users.index') }}" class="{{ request()->routeIs('admin.management-users.*') ? 'active' : '' }}" @if(request()->routeIs('admin.management-users.*')) aria-current="page" @endif><span class="nav-indicator"></span><span class="nav-icon">@include('admin.overview._icon', ['name' => 'users'])</span><span>Management users</span></a>@endif
                </nav>
            </section>@endif
        </div>
        <div class="sidebar-bottom"><span class="sidebar-account-caption">Signed in as</span><strong>{{ auth()->user()->name === 'CueArena Admin' ? 'CueBoard Admin' : auth()->user()->name }}</strong><span class="sidebar-role"><span aria-hidden="true"></span>{{ auth()->user()->type === 'admin' ? 'Administrator' : (auth()->user()->adminRoles()->pluck('name')->join(', ') ?: 'Management · No roles') }}</span></div>
    </aside>
    <section class="main-column">
        <header class="topbar">
            <div class="topbar-left"><button class="btn mobile-menu" type="button" onclick="document.getElementById('adminSidebar').classList.toggle('open')" aria-label="Open navigation">@include('admin.overview._icon', ['name' => 'menu'])<span>Menu</span></button><span class="topbar-label">CueBoard / Administration</span></div>
            <div class="topbar-actions"><button class="btn btn-small topbar-icon-button" type="button" id="themeToggle" aria-label="Switch to dark mode" title="Switch to dark mode"><span class="theme-target-icon theme-target-dark">@include('admin.overview._icon', ['name' => 'moon'])</span><span class="theme-target-icon theme-target-light">@include('admin.overview._icon', ['name' => 'sun'])</span></button><form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="btn btn-small topbar-icon-button" type="submit" aria-label="Sign out" title="Sign out">@include('admin.overview._icon', ['name' => 'power'])</button></form></div>
        </header>
        <main class="main-content @if(request()->routeIs('admin.package-requests.index')) package-requests-main @elseif(request()->routeIs('admin.package-requests.show')) package-request-detail-main @endif">
            @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="alert alert-error" role="alert">{{ session('error') }}</div>@endif
            @if($errors->any())<div class="alert" role="alert">{{ $errors->first() }}</div>@endif
            @php($adminBreadcrumbs = \App\Support\AdminNavigation::breadcrumbs(request()))
            @php($adminBackUrl = \App\Support\AdminNavigation::backUrl(request()))
            @if($adminBreadcrumbs || $adminBackUrl)
                <div class="admin-page-navigation">
                    <x-admin.breadcrumbs :items="$adminBreadcrumbs" />
                    @if($adminBackUrl)<x-admin.back-button :href="$adminBackUrl" />@endif
                </div>
            @endif
            @yield('content')
        </main>
    </section>
</div>
<script>
(()=>{
 const root=document.documentElement, saved=localStorage.getItem('cuearena-admin-theme');
 if(saved) root.dataset.theme=saved;
 const toggle=document.getElementById('themeToggle');
 const describeTheme=()=>{if(!toggle)return;const label=root.dataset.theme==='dark'?'Switch to light mode':'Switch to dark mode';toggle.setAttribute('aria-label',label);toggle.title=label};
 describeTheme(); toggle?.addEventListener('click',()=>{root.dataset.theme=root.dataset.theme==='dark'?'light':'dark';localStorage.setItem('cuearena-admin-theme',root.dataset.theme);describeTheme()});
 document.querySelectorAll('form[data-confirm]').forEach(form=>form.addEventListener('submit',async event=>{
   event.preventDefault(); const phrase=form.dataset.confirmPhrase;
   const opts={title:form.dataset.confirmTitle||'Please confirm',text:form.dataset.confirmText||'Continue with this action?',icon:form.dataset.confirmIcon||'warning',showCancelButton:true,confirmButtonText:form.dataset.confirmButton||'Continue',cancelButtonText:'Cancel',reverseButtons:true,buttonsStyling:false,customClass:{popup:'cuearena-swal-popup',title:'cuearena-swal-title',htmlContainer:'cuearena-swal-text',confirmButton:'cuearena-swal-confirm',cancelButton:'cuearena-swal-cancel'}};
   if(phrase){opts.input='text';opts.inputPlaceholder='Type '+phrase+' to confirm';opts.inputValidator=value=>value===phrase?undefined:'Enter '+phrase+' exactly to continue.'}
   if(!window.Swal){
     const confirmed=window.confirm((form.dataset.confirmTitle||'Please confirm')+'\n\n'+(form.dataset.confirmText||'Continue with this action?')+(phrase?'\n\nType '+phrase+' in the next prompt to confirm.':''));
     if(!confirmed)return;
     if(phrase&&window.prompt('Type '+phrase+' to continue.')!==phrase)return;
     form.submit(); return;
   }
   const result=await Swal.fire(opts); if(result.isConfirmed) form.submit();
 }));
 @if(session('success'))if(window.Swal)Swal.fire({toast:true,position:'top-end',icon:'success',title:@json(session('success')),showConfirmButton:false,timer:2400,timerProgressBar:true});@endif
})();
</script>
</body></html>
