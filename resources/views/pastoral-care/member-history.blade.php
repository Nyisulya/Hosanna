@extends('layouts.admin')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0"><i class="fas fa-history text-primary mr-2"></i> Pastoral Care History — {{ $member->full_name }}</h1>
            <p class="text-muted mb-0">{{ $member->member_number }} @if($member->phone) | {{ $member->phone }} @endif</p>
        </div>
        <a href="{{ route('pastoral-care.dashboard') }}" class="btn btn-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Back
        </a>
    </div>

    <div class="row">
        <div class="col-md-4">
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-home mr-1"></i> Visits ({{ $visits->count() }})</h3>
                </div>
                <div class="card-body p-0">
                    @forelse($visits as $visit)
                        <div class="p-3 border-bottom">
                            <div class="font-weight-bold">{{ $visit->visit_date ? \Carbon\Carbon::parse($visit->visit_date)->format('M d, Y') : 'N/A' }}</div>
                            <div class="text-sm text-muted">{{ $visit->purpose ?? $visit->notes ?? 'Pastoral Visit' }}</div>
                        </div>
                    @empty
                        <p class="p-3 text-muted mb-0">No visits recorded.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card card-outline card-warning">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-tasks mr-1"></i> Follow-Ups ({{ $followUps->count() }})</h3>
                </div>
                <div class="card-body p-0">
                    @forelse($followUps as $fu)
                        <div class="p-3 border-bottom">
                            <div class="font-weight-bold">{{ $fu->title ?? $fu->reason ?? 'Follow-Up' }}</div>
                            <div class="text-sm text-muted">Due: {{ $fu->due_date ? \Carbon\Carbon::parse($fu->due_date)->format('M d, Y') : 'N/A' }} — {{ ucfirst($fu->status ?? 'pending') }}</div>
                        </div>
                    @empty
                        <p class="p-3 text-muted mb-0">No follow-ups recorded.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card card-outline card-info">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-praying-hands mr-1"></i> Prayer Requests ({{ $prayers->count() }})</h3>
                </div>
                <div class="card-body p-0">
                    @forelse($prayers as $prayer)
                        <div class="p-3 border-bottom">
                            <div class="font-weight-bold">{{ $prayer->request_date ? \Carbon\Carbon::parse($prayer->request_date)->format('M d, Y') : 'N/A' }}</div>
                            <div class="text-sm text-muted">{{ $prayer->request ?? $prayer->title ?? '' }}</div>
                        </div>
                    @empty
                        <p class="p-3 text-muted mb-0">No prayer requests recorded.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
