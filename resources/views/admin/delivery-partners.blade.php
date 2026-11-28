@extends('layouts.admin')

@section('title', 'Driver approvals')
@section('heading', 'Drivers & assignments')

@section('content')
    <p class="page-description">Approve drivers only after checking identity and vehicle documents offline. Account access is managed from Users.</p>
    <section class="panel-card">
        <div class="panel-head"><div><h2>Delivery partners</h2><p>{{ number_format($deliveryPartners->total()) }} registered drivers</p></div></div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Driver</th><th>Vehicle</th><th>Account</th><th>Verification</th><th>Active deliveries</th><th>Action</th></tr></thead>
                <tbody>
                @forelse ($deliveryPartners as $partner)
                    <tr>
                        <td><span class="primary-cell">{{ $partner->name }}</span><span class="secondary-cell">{{ $partner->phone }}</span></td>
                        <td>{{ $partner->vehicle_type }}<span class="secondary-cell">{{ $partner->vehicle_registration }}</span></td>
                        <td><span class="pill {{ $partner->is_active ? '' : 'danger' }}">{{ $partner->is_active ? 'Active' : 'Suspended' }}</span></td>
                        <td><span class="pill {{ $partner->is_verified ? '' : 'warn' }}">{{ $partner->is_verified ? 'Approved' : 'Pending' }}</span></td>
                        <td>{{ $partner->active_deliveries_count }}</td>
                        <td>
                            @if (! $partner->is_verified && $partner->is_active)
                                <form method="post" action="{{ route('admin.delivery-partners.verify', $partner) }}">
                                    @csrf
                                    <label class="secondary-cell"><input type="checkbox" name="confirm_vehicle_check" value="1" required> Documents checked offline</label>
                                    <button class="button small" type="submit">Approve driver</button>
                                </form>
                            @elseif (! $partner->is_active)
                                <a class="button small secondary" href="{{ route('admin.users.index', ['q' => $partner->phone]) }}">Manage account</a>
                            @else
                                <span class="secondary-cell">Approved</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="empty-state" colspan="6">No delivery partners have registered yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $deliveryPartners->links() }}</div>
    </section>
@endsection
