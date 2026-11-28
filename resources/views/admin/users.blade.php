@extends('layouts.admin')

@section('title', 'User management')
@section('heading', 'Users & accounts')

@section('content')
    <p class="page-description">Search accounts, review roles, and suspend or reactivate access. Admin accounts cannot be suspended here.</p>
    <form class="filters" method="get" action="{{ route('admin.users.index') }}">
        <div class="field"><label for="q">Search name, phone, or email</label><input id="q" name="q" value="{{ $filters['q'] }}" placeholder="e.g. farmer or 98..."></div>
        <div class="field"><label for="role">Role</label><select id="role" name="role"><option value="">All roles</option>@foreach ($roles as $role)<option value="{{ $role }}" @selected($filters['role'] === $role)>{{ str_replace('_', ' ', ucfirst($role)) }}</option>@endforeach</select></div>
        <div class="field"><label for="account_status">Account status</label><select id="account_status" name="account_status"><option value="">All statuses</option><option value="active" @selected($filters['account_status'] === 'active')>Active</option><option value="suspended" @selected($filters['account_status'] === 'suspended')>Suspended</option></select></div>
        <button class="button" type="submit">Apply filters</button>
    </form>

    <section class="panel-card">
        <div class="panel-head"><div><h2>Registered accounts</h2><p>{{ number_format($users->total()) }} matching accounts</p></div></div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Account</th><th>Role</th><th>Verification</th><th>Status</th><th>Joined</th><th>Action</th></tr></thead>
                <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td><span class="primary-cell">{{ $user->name }}</span><span class="secondary-cell">{{ $user->phone }}{{ $user->email ? ' · '.$user->email : '' }}</span></td>
                        <td><span class="pill neutral">{{ str_replace('_', ' ', $user->role) }}</span></td>
                        <td>
                            @if ($user->role === 'delivery_partner')
                                <span class="pill {{ $user->is_verified ? '' : 'warn' }}">{{ $user->is_verified ? 'Driver approved' : 'Driver pending' }}</span>
                            @else
                                <span class="secondary-cell">—</span>
                            @endif
                        </td>
                        <td><span class="pill {{ $user->is_active ? '' : 'danger' }}">{{ $user->is_active ? 'Active' : 'Suspended' }}</span></td>
                        <td>{{ $user->created_at?->format('d M Y') }}</td>
                        <td>
                            @if ($user->role !== 'admin')
                                <form class="action-form" method="post" action="{{ route('admin.users.status', $user) }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="is_active" value="{{ $user->is_active ? 0 : 1 }}">
                                    <button class="button small {{ $user->is_active ? 'danger' : 'secondary' }}" type="submit">{{ $user->is_active ? 'Suspend' : 'Reactivate' }}</button>
                                </form>
                            @else
                                <span class="secondary-cell">Protected</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="empty-state" colspan="6">No accounts match those filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $users->links() }}</div>
    </section>
@endsection
