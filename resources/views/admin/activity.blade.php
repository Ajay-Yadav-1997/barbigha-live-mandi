@extends('layouts.admin')

@section('title', 'Admin activity log')
@section('heading', 'Admin activity')

@section('content')
    <p class="page-description">A record of reversible account and listing moderation actions.</p>
    <section class="panel-card">
        <div class="activity-list">
            @forelse ($activities as $activity)
                <div class="activity-item">
                    <span class="activity-dot"></span>
                    <div class="activity-copy">
                        {{ str_replace(['.', '_'], [' · ', ' '], $activity->action) }}
                        <small>{{ $activity->actor?->name ?? 'Former admin' }} · {{ $activity->subject_type }} #{{ $activity->subject_id }} · {{ $activity->created_at->format('d M Y, h:i A') }}</small>
                        @if ($activity->details)<small>{{ $activity->details }}</small>@endif
                    </div>
                </div>
            @empty
                <div class="empty-state">No admin changes have been recorded yet.</div>
            @endforelse
        </div>
        <div class="pagination">{{ $activities->links() }}</div>
    </section>
@endsection
