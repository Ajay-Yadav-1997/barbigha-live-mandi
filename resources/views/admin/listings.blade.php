@extends('layouts.admin')

@section('title', 'Listing moderation')
@section('heading', 'Crop listings')

@section('content')
    <p class="page-description">Hide an open listing from buyers with a recorded reason. Restore it later; listings are never permanently deleted here.</p>
    <form class="filters" method="get" action="{{ route('admin.listings.index') }}">
        <div class="field"><label for="q">Search crop, village, district, or farmer</label><input id="q" name="q" value="{{ $filters['q'] }}" placeholder="Search listings"></div>
        <div class="field"><label for="status">Listing status</label><select id="status" name="status"><option value="">All statuses</option>@foreach ($statuses as $status)<option value="{{ $status }}" @selected($filters['status'] === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>@endforeach</select></div>
        <div class="field"><label for="visibility">Visibility</label><select id="visibility" name="visibility"><option value="">All</option><option value="visible" @selected($filters['visibility'] === 'visible')>Visible</option><option value="hidden" @selected($filters['visibility'] === 'hidden')>Hidden</option></select></div>
        <button class="button" type="submit">Apply filters</button>
    </form>
    <section class="panel-card">
        <div class="panel-head"><div><h2>Listings</h2><p>{{ number_format($listings->total()) }} matching records</p></div></div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Crop</th><th>Farmer / location</th><th>Quantity</th><th>Status</th><th>Visibility / note</th><th>Moderation</th></tr></thead>
                <tbody>
                @forelse ($listings as $listing)
                    <tr>
                        <td><span class="primary-cell">{{ $listing->crop_name }}</span><span class="secondary-cell">#{{ $listing->id }} · {{ $listing->created_at->format('d M Y') }}</span></td>
                        <td>{{ $listing->farmer->name }}<span class="secondary-cell">{{ $listing->village }}, {{ $listing->district }}</span></td>
                        <td>{{ number_format((float) $listing->quantity_quintal, 2) }} q</td>
                        <td><span class="pill neutral">{{ str_replace('_', ' ', $listing->status) }}</span></td>
                        <td>
                            <span class="pill {{ $listing->is_hidden ? 'danger' : '' }}">{{ $listing->is_hidden ? 'Hidden' : 'Visible' }}</span>
                            @if ($listing->moderation_note)<span class="secondary-cell">{{ $listing->moderation_note }}</span>@endif
                        </td>
                        <td>
                            @if ($listing->is_hidden)
                                <form method="post" action="{{ route('admin.listings.visibility', $listing) }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="action" value="restore">
                                    <button class="button small secondary" type="submit">Restore</button>
                                </form>
                            @elseif (in_array($listing->status, ['listed', 'offers_received'], true))
                                <form class="action-form" method="post" action="{{ route('admin.listings.visibility', $listing) }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="action" value="hide">
                                    <input class="action-note" name="moderation_note" required maxlength="500" placeholder="Reason required">
                                    <button class="button small danger" type="submit">Hide</button>
                                </form>
                            @else
                                <span class="secondary-cell">Not an open listing</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="empty-state" colspan="6">No listings match those filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $listings->links() }}</div>
    </section>
@endsection
