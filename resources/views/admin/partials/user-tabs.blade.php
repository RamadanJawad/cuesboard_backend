<nav class="directory-tabs" aria-label="User management sections">
    @can('users.view')<a href="{{ route('admin.users.index') }}" class="{{ request()->routeIs('admin.users.index', 'admin.users.show') ? 'active' : '' }}">All Users</a>@endcan
    @can('players.view')<a href="{{ route('admin.players.index') }}" class="{{ request()->routeIs('admin.players.*') ? 'active' : '' }}">Players</a>@endcan
    @can('organizers.view')<a href="{{ route('admin.organizers.index') }}" class="{{ request()->routeIs('admin.organizers.*') ? 'active' : '' }}">Organizers</a>@endcan
</nav>
